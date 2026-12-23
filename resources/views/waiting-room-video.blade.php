{{-- Plays one video, to check that it works. Needs $video. --}}
<video src="{{ $video->url }}" controls preload="metadata" style="width: 100%; max-height: 60vh; background: #000"></video>
