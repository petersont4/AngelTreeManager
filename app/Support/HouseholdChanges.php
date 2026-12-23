<?php

namespace App\Support;

use App\Enums\NoteType;
use App\Models\Child;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\PaperForm;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Writes down what someone changed about a household, by comparing its details
 * from before and after. Wrap anything that changes a household in record().
 */
class HouseholdChanges
{
    /**
     * Make a change, and add a note to the household of what is different.
     *
     * Only once the registration is finished: until then it is still being filled in.
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public static function record(Household $household, Closure $change): mixed
    {
        if (! $household->isComplete()) {
            return $change();
        }

        return DB::transaction(function () use ($household, $change) {
            $before = self::details($household->fresh());
            $result = $change();
            $lines = self::compare($before, self::details($household->fresh()));

            if ($lines !== []) {
                $household->notes()->create(['type' => NoteType::Change, 'body' => implode("\n", $lines)]);
            }

            return $result;
        });
    }

    /**
     * Everything worth a note, in parts: the household itself, each child, each other person and each card.
     *
     * @return array<string, array{name: string, answers: array<string, ?string>}>
     */
    private static function details(Household $household): array
    {
        $parts = ['household' => ['name' => '', 'answers' => [
            'Guardian\'s first name' => $household->guardian_first_name,
            'Guardian\'s last name' => $household->guardian_last_name,
            'Relationship to the children' => $household->guardian_relationship,
            'Guardian\'s birthday' => $household->guardian_birthday?->format('M j, Y'),
            'Address' => $household->address,
            'Address 2' => $household->address_2,
            'City' => $household->city,
            'State' => $household->state,
            'Zip' => $household->zip,
            'Phone number' => $household->phone,
            'Email address' => $household->email,
            'ID checked' => $household->id_checked ? 'Yes' : 'No',
            'Pickup appointment' => $household->pickup_at?->format('M j, Y g:i A'),
            'Note about the household' => $household->registrationNote?->body,
        ]]];

        $household->children->each(function (Child $child) use (&$parts) {
            $parts["child {$child->id}"] = ['name' => "Child {$child->name}", 'answers' => [
                'First name' => $child->first_name,
                'Last name' => $child->last_name,
                'Birthday' => $child->birthday?->format('M j, Y'),
                'Gender' => $child->gender?->getLabel(),
                'Shirt size' => $child->shirt_size,
                'Pants size' => $child->pants_size,
                'Shoe size' => $child->shoe_size,
                'First wish' => $child->wishes->get(0)?->description,
                'Second wish' => $child->wishes->get(1)?->description,
                'Note' => $child->registrationNote?->body,
            ]];
        });

        $household->householdMembers->each(function (HouseholdMember $member) use (&$parts) {
            $parts["member {$member->id}"] = ['name' => 'Household member '.trim("{$member->first_name} {$member->last_name}"), 'answers' => [
                'First name' => $member->first_name,
                'Last name' => $member->last_name,
                'Birthday' => $member->birthday?->format('M j, Y'),
                'Relationship' => $member->relationship,
                'Phone number' => $member->phone,
                'Email address' => $member->email,
            ]];
        });

        $household->paperForms->each(function (PaperForm $form) use (&$parts) {
            $parts["card {$form->id}"] = ['name' => 'Appointment card '.Barcode::readable($form->code), 'answers' => []];
        });

        return $parts;
    }

    /**
     * @param  array<string, array{name: string, answers: array<string, ?string>}>  $before
     * @param  array<string, array{name: string, answers: array<string, ?string>}>  $after
     * @return array<string>
     */
    private static function compare(array $before, array $after): array
    {
        $lines = [];

        foreach ($before as $key => ['name' => $name, 'answers' => $answers]) {
            if (! isset($after[$key])) {
                $lines[] = "{$name}: removed";

                continue;
            }

            foreach ($answers as $question => $old) {
                $new = $after[$key]['answers'][$question];

                if ((string) $old !== (string) $new) {
                    $lines[] = ($name === '' ? $question : "{$name}, ".lcfirst($question)).': '.match (true) {
                        blank($old) => "added \"{$new}\"",
                        blank($new) => "removed \"{$old}\"",
                        default => "\"{$old}\" changed to \"{$new}\"",
                    };
                }
            }
        }

        foreach (array_diff_key($after, $before) as ['name' => $name]) {
            $lines[] = "{$name}: added";
        }

        return $lines;
    }
}
