<?php

namespace Tests\Feature;

use App\Models\PsychologistProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PsychologistBioLengthTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_psychologist_forms_enforce_the_bio_character_limit(): void
    {
        $bio = str_repeat('أ', 200);
        $registration = ['role' => 'PSYCHOLOGIST'];

        $this->postJson(route('register'), $registration + ['bio' => $bio])
            ->assertUnprocessable()
            ->assertJsonMissingValidationErrors('bio');
        $this->postJson(route('register'), $registration + ['bio' => $bio.'أ'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bio');

        $psychologist = User::factory()->create(['role' => 'PSYCHOLOGIST']);
        $profile = PsychologistProfile::create([
            'user_id' => $psychologist->id,
            'first_name' => 'Test',
            'last_name' => 'Psychologist',
            'date_of_birth' => '1990-01-01',
            'bio' => 'Existing bio.',
            'price_per_session' => 60,
            'cv' => 'test.pdf',
            'country' => 'Tunisia',
            'city' => 'Tunis',
            'phone' => '+21612345678',
            'languages' => ['arabic'],
            'is_approved' => true,
        ]);

        $this->actingAs($psychologist)
            ->postJson(route('psychologist.profile.self.update'), ['bio' => $bio.'أ'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bio');

        $this->actingAs(User::factory()->create(['role' => 'ADMIN']))
            ->postJson(route('psychologist-profiles.store'), ['bio' => $bio.'أ'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bio');
        $this->patchJson(route('psychologist-profiles.update', $profile), ['bio' => $bio.'أ'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('bio');

        $this->assertSame('Existing bio.', $profile->fresh()->bio);
    }
}
