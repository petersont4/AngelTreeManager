<?php

use App\Models\WaitingRoomVideo;

// Only what differs from Livewire's own settings, in vendor/livewire/livewire/config/livewire.php.
return [

    // Livewire allows 12 MB and 5 minutes, which is too little for the waiting room videos.
    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:'.WaitingRoomVideo::MAX_MEGABYTES * 1024],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => ['mp4'],
        'max_upload_time' => 60,
        'cleanup' => true,
    ],

];
