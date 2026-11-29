<?php

namespace Tests\Feature;

use App\Models\Expertise;
use App\Models\Specialisation;
use App\Models\User;
use Database\Seeders\PsychologistCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PsychologistCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_can_be_seeded_twice_with_all_three_translations(): void
    {
        $existing = Specialisation::create(['name' => 'Neuropsychologie clinique']);
        $this->seed(PsychologistCatalogSeeder::class);
        $this->seed(PsychologistCatalogSeeder::class);

        $this->assertDatabaseCount('specialisations', 8);
        $this->assertDatabaseCount('expertises', 24);
        $this->assertSame('neuropsychology', $existing->refresh()->catalog_key);

        foreach (Specialisation::all()->concat(Expertise::all()) as $entry) {
            $this->assertSame(['fr', 'en', 'ar'], array_keys($entry->translations));
            $this->assertSame($entry->name, $entry->translations['fr']);
        }
    }

    public function test_only_an_admin_can_review_other_entries_and_only_accepted_entries_are_public(): void
    {
        $this->seed(PsychologistCatalogSeeder::class);
        $psychologist = User::factory()->create(['role' => 'PSYCHOLOGIST', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'ADMIN', 'is_active' => true]);
        $details = [
            'first_name' => 'Test',
            'last_name' => 'Psychologist',
            'date_of_birth' => '1990-01-01',
            'country' => 'Tunisia',
            'city' => 'Tunis',
            'phone' => '12345678',
            'bio' => 'Professional background',
            'price_per_session' => 100,
            'languages' => ['french'],
        ];
        $profile = $psychologist->psychologistProfile()->create($details + ['cv' => 'cv.pdf']);
        $updateUrl = route('psychologist.profile.self.update');
        $details['specialisation_ids'] = [Specialisation::where('catalog_key', 'other')->value('id')];
        $details['expertise_ids'] = [Expertise::where('catalog_key', 'other')->value('id')];

        $this->actingAs($psychologist)->postJson($updateUrl, $details)
            ->assertUnprocessable()->assertJsonValidationErrors(['other_specialisation', 'other_expertise']);
        $this->postJson($updateUrl, array_replace($details, ['expertise_ids' => Expertise::limit(9)->pluck('id')->all()]))
            ->assertUnprocessable()->assertJsonValidationErrors('expertise_ids');

        $details['other_specialisation'] = 'Custom degree program';
        $details['other_expertise'] = 'Custom practice area';
        $this->post($updateUrl, $details)->assertRedirect(route('psychologist.profile.self'));

        $specialisation = $profile->catalogProposals()->where('kind', 'specialisation')->firstOrFail();
        $expertise = $profile->catalogProposals()->where('kind', 'expertise')->firstOrFail();
        $this->assertSame('pending', $specialisation->status);
        $this->assertSame('pending', $expertise->status);
        $this->assertSame([], $profile->fresh()->publicCatalog('specialisation'));
        $this->assertSame([], $profile->fresh()->publicCatalog('expertise'));

        $specialisationReview = route('psychologist-profiles.catalog-proposals.review', [$profile, $specialisation]);
        $expertiseReview = route('psychologist-profiles.catalog-proposals.review', [$profile, $expertise]);
        $this->patchJson($specialisationReview, ['status' => 'accepted'])->assertForbidden();

        $this->actingAs($admin)->patchJson($specialisationReview, ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('status', 'accepted');
        $this->patchJson($expertiseReview, ['status' => 'rejected'])
            ->assertOk()->assertJsonPath('status', 'rejected');
        $this->assertSame('Custom degree program', $profile->fresh()->publicCatalog('specialisation')[0]['name']);
        $this->assertSame([], $profile->fresh()->publicCatalog('expertise'));

        $this->actingAs($psychologist)->post($updateUrl, $details)->assertRedirect();
        $this->assertSame('accepted', $specialisation->refresh()->status);
        $details['other_specialisation'] = 'Updated degree program';
        $this->post($updateUrl, $details)->assertRedirect();
        $this->assertSame([], $profile->fresh()->publicCatalog('specialisation'));
        $this->actingAs($admin)->patchJson($specialisationReview, ['status' => 'accepted'])->assertNotFound();
    }
}
