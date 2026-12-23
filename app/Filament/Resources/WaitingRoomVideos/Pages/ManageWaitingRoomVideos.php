<?php

namespace App\Filament\Resources\WaitingRoomVideos\Pages;

use App\Filament\Resources\WaitingRoomVideos\WaitingRoomVideoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Facades\Storage;

class ManageWaitingRoomVideos extends ManageRecords
{
    protected static string $resource = WaitingRoomVideoResource::class;

    protected ?string $subheading = 'These play one after another on the waiting room display, over and over. Drag them into the order you want.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Upload a video')
                ->modalHeading('Upload a video')
                ->modalSubmitActionLabel('Save')
                ->createAnother(false)
                ->mutateDataUsing(fn (array $data) => [
                    ...$data,
                    'size' => Storage::disk('public')->size($data['path']),
                ]),
        ];
    }
}
