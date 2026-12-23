<?php

namespace Tests\Feature;

use App\Filament\Resources\WaitingRoomVideos\Pages\ManageWaitingRoomVideos;
use App\Models\User;
use App\Models\WaitingRoomVideo;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class WaitingRoomVideoTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    /** The first bytes of an MP4 file. */
    private const MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function openAs(string $role): void
    {
        $this->actingAs(User::factory()->create()->assignRole($role));
    }

    public function test_a_video_can_be_uploaded(): void
    {
        $this->openAs('Administrator');

        Livewire::test(ManageWaitingRoomVideos::class)
            ->callAction('create', [
                'name' => 'Snow',
                'path' => UploadedFile::fake()->createWithContent('snow.mp4', self::MP4)->mimeType('video/mp4'),
            ])
            ->assertHasNoFormErrors();

        $video = WaitingRoomVideo::sole();
        $this->assertSame('Snow', $video->name);
        $this->assertSame(strlen(self::MP4), $video->size);
        $this->assertStringEndsWith('.mp4', $video->path);
        Storage::disk('public')->assertExists($video->path);
    }

    public function test_the_name_of_the_file_never_decides_how_it_is_saved(): void
    {
        $this->openAs('Administrator');

        Livewire::test(ManageWaitingRoomVideos::class)->callAction('create', [
            'name' => 'Trick',
            'path' => UploadedFile::fake()->createWithContent('trick.html', self::MP4.'<script></script>')->mimeType('video/mp4'),
        ])->assertHasNoFormErrors();

        $this->assertStringEndsWith('.mp4', WaitingRoomVideo::sole()->path);
        $this->assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_other_files_are_refused(): void
    {
        $this->openAs('Administrator');

        Livewire::test(ManageWaitingRoomVideos::class)
            ->callAction('create', [
                'name' => 'Notes',
                'path' => UploadedFile::fake()->createWithContent('notes.mp4', 'Not a video')->mimeType('text/plain'),
            ])
            ->assertHasFormErrors(['path']);

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseEmpty('waiting_room_videos');
    }

    public function test_deleting_a_video_deletes_its_file(): void
    {
        $this->openAs('Administrator');
        $video = WaitingRoomVideo::factory()->create();
        Storage::disk('public')->put($video->path, self::MP4);

        Livewire::test(ManageWaitingRoomVideos::class)
            ->callAction(TestAction::make('delete')->table($video));

        $this->assertModelMissing($video);
        Storage::disk('public')->assertMissing($video->path);
    }

    public function test_videos_can_be_put_in_another_order(): void
    {
        $this->openAs('Administrator');
        [$first, $second] = WaitingRoomVideo::factory()->count(2)->create();

        Livewire::test(ManageWaitingRoomVideos::class)
            ->call('reorderTable', [$second->id, $first->id])
            ->assertCanSeeTableRecords([$second, $first], inOrder: true);
    }

    public function test_others_need_the_permission(): void
    {
        $this->openAs('Waiting room display');

        $this->get('/waiting-room-videos')->assertForbidden();
    }
}
