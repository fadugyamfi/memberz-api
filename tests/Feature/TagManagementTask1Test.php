<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use App\Models\OrganisationMemberCategory;
use App\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagManagementTask1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Mail::fake();
    }

    public function test_members_can_be_tagged_and_filtered_by_tags(): void
    {
        $user = \App\Models\MemberAccount::factory()->create();
        $organisation = Organisation::factory()->create(['member_account_id' => $user->id]);
        $category = OrganisationMemberCategory::factory()->create([
            'organisation_id' => $organisation->id,
        ]);

        $memberRecord = OrganisationMember::factory()->create([
            'organisation_id' => $organisation->id,
            'member_id' => Member::factory()->create()->id,
            'organisation_member_category_id' => $category->id,
        ]);

        $tag = Tag::create([
            'organisation_id' => $organisation->id,
            'name' => ['en' => 'Alpha'],
            'type' => 'membership',
        ]);

        $memberRecord->syncTagsWithType(['Alpha'], 'membership');

        $this->assertCount(1, $memberRecord->fresh()->tags);
        $this->assertTrue($memberRecord->fresh()->hasTag('Alpha', 'membership'));

        $this->assertSame(1, OrganisationMember::query()
            ->whereHas('tags', fn ($query) => $query->whereIn('tags.id', [$tag->id]))
            ->count());
    }
}
