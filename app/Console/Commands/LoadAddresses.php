<?php

namespace App\Console\Commands;

use App\Models\StreetAddress;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Overture Maps publishes the addresses of the whole country every month, in files made for
 * a database called DuckDB. DuckDB downloads only the parts of them with our zip codes.
 */
#[Signature('app:load-addresses')]
#[Description('Download the addresses of your area, to suggest while people type')]
class LoadAddresses extends Command
{
    public function handle(): int
    {
        $zipCodes = array_filter(array_map(trim(...), explode(',', config('services.addresses.zip_codes'))), fn (string $digits) => $digits !== '');

        if ($zipCodes === [] || array_filter($zipCodes, fn (string $digits) => ! preg_match('/^\d{2,5}$/', $digits)) !== []) {
            $this->error('Set ADDRESS_ZIP_CODES in .env to the first 2 to 5 digits of your zip codes, separated by commas, such as 410,45202.');

            return self::FAILURE;
        }

        $file = tempnam(sys_get_temp_dir(), 'addresses');

        try {
            $release = $this->latestRelease();
            $this->info("Downloading the addresses of {$release}. This can take a few minutes.");
            $this->download($release, $zipCodes, $file);
            $count = $this->save($file);
        } catch (HttpClientException|RuntimeException $exception) {
            $this->error("The addresses were not loaded, and nothing was changed. {$exception->getMessage()}");

            return self::FAILURE;
        } finally {
            @unlink($file);
        }

        $this->info(number_format($count).' addresses are ready to be suggested.');

        return self::SUCCESS;
    }

    /** Only the last few releases are kept online, and they are named after their date. */
    private function latestRelease(): string
    {
        $list = Http::timeout(30)->get(config('services.addresses.list_url'), [
            'list-type' => 2, 'prefix' => 'release/', 'delimiter' => '/',
        ])->throw()->body();

        preg_match_all('~<Prefix>release/(\d{4}-\d{2}-\d{2}\.\d+)/</Prefix>~', $list, $matches);

        return collect($matches[1])->sort()->last() ?? throw new RuntimeException('No list of addresses was found online.');
    }

    /** @param  array<string>  $zipCodes  Only digits, so they are safe to put in the question. */
    private function download(string $release, array $zipCodes, string $file): void
    {
        $extensions = storage_path('app/duckdb');
        $region = config('services.addresses.region');
        $addresses = config('services.addresses.bucket')."/release/{$release}/theme=addresses/type=address/*";
        // From 410 up to, but not including, "410:", because a colon comes right after the 9.
        // Unlike LIKE, this lets DuckDB skip the parts of the files with other zip codes.
        $inOurArea = implode(' OR ', array_map(fn (string $digits) => "(postcode >= '{$digits}' AND postcode < '{$digits}:')", $zipCodes));

        // These files are open to everyone. A key for another part of the site would be refused.
        $noKeys = ['AWS_ACCESS_KEY_ID' => false, 'AWS_SECRET_ACCESS_KEY' => false, 'AWS_SESSION_TOKEN' => false];

        $result = Process::timeout(1800)->env($noKeys)->run(['duckdb', '-bail', '-c', <<<SQL
            SET extension_directory = '{$extensions}';
            INSTALL httpfs;
            LOAD httpfs;
            SET s3_region = '{$region}';
            SET memory_limit = '1GB';
            COPY (
                SELECT DISTINCT number, street, coalesce(postal_city, address_levels[2].value) AS city, address_levels[1].value AS state, left(postcode, 5) AS zip
                FROM read_parquet('{$addresses}')
                WHERE country = 'US' AND number IS NOT NULL AND street IS NOT NULL AND ({$inOurArea})
            ) TO '{$file}' (FORMAT csv, HEADER false);
            SQL]);

        if ($result->failed()) {
            throw new RuntimeException(trim($result->errorOutput()) ?: 'The download failed.');
        }
    }

    private function save(string $file): int
    {
        return DB::transaction(function () use ($file) {
            StreetAddress::query()->delete();

            LazyCollection::make(function () use ($file) {
                $lines = fopen($file, 'r');

                while (($line = fgetcsv($lines, escape: '')) !== false) {
                    yield $line;
                }

                fclose($lines);
            })
                // Leave out incomplete ones. Now and then the city is a zip code or "<Null>".
                ->filter(fn (array $line) => count($line) === 5 && ! in_array('', array_map(trim(...), $line), true) && preg_match('/^\pL/u', $line[2]))
                ->map(fn (array $line) => $this->tidy(...$line))
                ->chunk(1000)
                // The same address can be in there twice, such as in capitals or for each apartment.
                ->each(fn (LazyCollection $addresses) => StreetAddress::query()->insertOrIgnore($addresses->values()->all()));

            return StreetAddress::query()->count() ?: throw new RuntimeException('There are no addresses for these zip codes.');
        });
    }

    /** @return array<string, string> */
    private function tidy(string $number, string $street, string $city, string $state, string $zip): array
    {
        // "12 -A" is 12-A, and "750 750" is 750.
        $number = Str::lower(preg_replace(['/\s+-\s*/', '/^(\S+) \1$/'], ['-', '$1'], Str::squish($number)));
        $street = preg_replace(
            // "West 5th Street West" is West 5th Street.
            ['/^United States (?=Highway|Route)/i', '/\bFt\.? (?=\pL)/i', '/^(North|South|East|West) (.+) \1$/i'],
            ['US ', 'Fort ', '$1 $2'],
            Str::squish($street),
        );
        // "FT MITCHELL KY" is Fort Mitchell.
        $city = preg_replace(['/ '.preg_quote($state, '/').'$/i', '/^Ft\.? /i'], ['', 'Fort '], Str::squish($city));
        $street = $this->withoutCapitals($street, $state);
        $city = $this->withoutCapitals($city, $state);

        return [
            'number' => $number,
            'street' => $street,
            'city' => $city,
            'state' => $state,
            'zip' => $zip,
            'words' => StreetAddress::wordsFor($street, $city, $state, $zip),
        ];
    }

    /** "MCCARRON Lane" becomes McCarron Lane and "5TH" becomes 5th. "US", "NE" and the state stay in capitals. */
    private function withoutCapitals(string $text, string $state): string
    {
        $text = preg_replace_callback(
            '/\d+(?:ST|ND|RD|TH)\b|\b(?!(?:US|NE|NW|SE|SW|'.preg_quote($state, '/').')\b)(MC)?(\p{Lu})(\p{Lu}+)/u',
            fn (array $match) => isset($match[2]) ? Str::title($match[1]).$match[2].Str::lower($match[3]) : Str::lower($match[0]),
            $text,
        );

        return preg_replace('/\'S\b/', "'s", $text);
    }
}
