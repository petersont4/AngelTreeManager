<?php

namespace Tests\Feature;

use App\Enums\TagStepType;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use App\Models\Wish;
use App\Support\Barcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagStepsTest extends TestCase
{
    use RefreshDatabase;

    private ProgramYear $year;

    private Location $mall;

    private User $user;

    private Wish $wish;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create();
        $this->year->locations()->attach($this->mall);

        $household = Household::factory()->for($this->year)->create();
        $household->forceFill(['completed_at' => now()])->save();
        $child = $household->children()->create(['first_name' => 'Ana', 'last_name' => 'Example']);
        $this->wish = $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
    }

    private function print(): PrintRun
    {
        return PrintRun::start($this->year, $this->mall, $this->user, Wish::findMany([$this->wish->id]));
    }

    private function assertStatus(bool $received, bool $needsReprint): void
    {
        $wish = $this->wish->fresh();

        $this->assertSame($received, $wish->receivedStep() !== null);
        $this->assertSame($received, Wish::query()->received()->exists());
        $this->assertSame($needsReprint, $wish->needsReprintStep() !== null);
        $this->assertSame($needsReprint, Wish::query()->needsReprint()->exists());
    }

    public function test_a_received_tag_is_counted_once_with_who_and_when(): void
    {
        $run = $this->print();
        $this->assertStatus(received: false, needsReprint: false);

        $this->travelTo('2027-12-01 10:00');
        $this->assertTrue($this->wish->addStep(TagStepType::Received, $run, $this->user));
        $this->assertFalse($this->wish->addStep(TagStepType::Received, $run, $this->user));
        $this->assertFalse($this->wish->addStep(TagStepType::NeedsReprint, $run, $this->user));

        $this->assertStatus(received: true, needsReprint: false);
        $step = $this->wish->steps()->sole();
        $this->assertTrue($step->user->is($this->user));
        $this->assertTrue($step->printRun->is($run));
        $this->assertSame('2027-12-01 10:00', $step->created_at->format('Y-m-d H:i'));
    }

    public function test_reprinting_clears_the_mark_and_cancelling_the_reprint_brings_it_back(): void
    {
        $this->wish->addStep(TagStepType::NeedsReprint, $this->print(), $this->user);
        $this->assertStatus(received: false, needsReprint: true);

        $reprint = $this->print();
        $this->assertStatus(received: false, needsReprint: false);

        $reprint->cancel();
        $this->assertStatus(received: false, needsReprint: true);
    }

    public function test_a_tag_marked_for_a_reprint_can_still_be_received(): void
    {
        $run = $this->print();
        $this->wish->addStep(TagStepType::NeedsReprint, $run, $this->user);

        $this->assertTrue($this->wish->addStep(TagStepType::Received, $run, $this->user));
        $this->assertStatus(received: true, needsReprint: false);
    }

    public function test_a_gift_received_with_an_old_copy_counts_for_the_wish(): void
    {
        $old = $this->print();
        $new = $this->print();

        $this->wish->addStep(TagStepType::Received, $old, $this->user);
        $this->assertStatus(received: true, needsReprint: false);

        $new->cancel();
        $this->assertStatus(received: true, needsReprint: false);

        // Not even with every printing cancelled is it printed as a new tag.
        $old->cancel();
        $this->assertCount(0, Wish::pendingTagsFor($this->year, $this->mall));
    }

    public function test_a_mistake_can_be_taken_back(): void
    {
        $run = $this->print();
        $this->wish->addStep(TagStepType::Received, $run, $this->user);

        $this->wish->cancelReceived();

        $this->assertStatus(received: false, needsReprint: false);
        $this->assertDatabaseCount('tag_steps', 1);
        $this->assertTrue($this->wish->addStep(TagStepType::NeedsReprint, $run, $this->user));
        $this->assertStatus(received: false, needsReprint: true);
    }

    public function test_a_tag_is_found_by_the_code_of_any_copy(): void
    {
        $codes = [$this->print(), $this->print()];

        foreach ($codes as $run) {
            $code = $run->wishes()->sole()->pivot->tag_code;
            $this->assertTrue(Wish::findByTagCode(strtolower(Barcode::readable($code)))->is($this->wish));
        }

        $this->assertNull(Wish::findByTagCode('BAG-2222-2222'));
    }
}
