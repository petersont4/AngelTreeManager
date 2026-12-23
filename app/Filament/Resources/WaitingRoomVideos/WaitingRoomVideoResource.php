<?php

namespace App\Filament\Resources\WaitingRoomVideos;

use App\Filament\BackToOrderAction;
use App\Filament\Resources\WaitingRoomVideos\Pages\ManageWaitingRoomVideos;
use App\Filament\SortText;
use App\Models\WaitingRoomVideo;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class WaitingRoomVideoResource extends Resource
{
    protected static ?string $model = WaitingRoomVideo::class;

    protected static ?string $navigationLabel = 'Waiting room videos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFilm;

    protected static string|UnitEnum|null $navigationGroup = 'Site setup';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->helperText('Only shown in this list.')
                    ->required()
                    ->maxLength(255),
                FileUpload::make('path')
                    ->label('Video')
                    ->helperText('An MP4 (H.264) or WebM file, up to '.Number::fileSize(WaitingRoomVideo::MAX_MEGABYTES * 1024 * 1024).'. Keep this window open until the upload is done.')
                    ->acceptedFileTypes(array_keys(WaitingRoomVideo::TYPES))
                    ->maxSize(WaitingRoomVideo::MAX_MEGABYTES * 1024)
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::keep($file))
                    ->required()
                    ->visibleOn('create'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Sorting is only for looking. The videos always play in the order they were dragged into.
            ->defaultSort(fn (Builder $query) => $query->inOrder())
            ->headerActions([BackToOrderAction::make('Back to playing order')])
            ->reorderable('position')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->sortable(query: SortText::by('name')),
                TextColumn::make('size')
                    ->sortable()
                    ->formatStateUsing(fn (int $state) => Number::fileSize($state)),
                TextColumn::make('created_at')
                    ->label('Uploaded')
                    ->sortable()
                    ->dateTime('M j, Y g:i A')
                    ->visibleFrom('md'),
            ])
            ->recordActions([
                Action::make('play')
                    ->icon(Heroicon::OutlinedPlay)
                    // Gray like Rename, so only Delete stands out.
                    ->color('gray')
                    ->modalHeading(fn (WaitingRoomVideo $record) => $record->name)
                    ->modalContent(fn (WaitingRoomVideo $record) => view('waiting-room-video', ['video' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                EditAction::make()->label('Rename'),
                DeleteAction::make()
                    ->modalDescription('The file is deleted from the server, and the video stops playing in the waiting room.'),
            ])
            ->emptyStateHeading('No videos yet')
            ->emptyStateDescription('Without a video, the waiting room display shows the called households on the whole screen.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageWaitingRoomVideos::route('/'),
        ];
    }

    /**
     * Move an uploaded file to where the web server can send it from. Both places are on the same
     * drive, so this is instant and needs no room for a second copy.
     */
    private static function keep(TemporaryUploadedFile $file): string
    {
        // The extension comes from what is in the file, not from its name. The web server would
        // run a file that is called .php.
        $type = File::mimeType($file->getRealPath());
        $path = 'waiting-room-videos/'.Str::random(40).'.'.WaitingRoomVideo::TYPES[$type];

        $disk = Storage::disk('public');
        $disk->makeDirectory('waiting-room-videos');
        File::move($file->getRealPath(), $disk->path($path));

        return $path;
    }
}
