<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PasskeyRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_remove_their_own_passkey(): void
    {
        $user = User::factory()->create();
        $id = $this->passkeyFor($user);

        $this->actingAs($user)
            ->delete(route('passkeys.destroy', $id))
            ->assertRedirect()
            ->assertSessionHas('status', 'Passkey removed.');

        $this->assertDatabaseMissing('passkeys', ['id' => $id]);
    }

    public function test_a_user_cannot_remove_another_users_passkey(): void
    {
        $id = $this->passkeyFor(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->delete(route('passkeys.destroy', $id))
            ->assertForbidden();

        $this->assertDatabaseHas('passkeys', ['id' => $id]);
    }

    public function test_an_unknown_passkey_is_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->delete(route('passkeys.destroy', 999))
            ->assertNotFound();
    }

    private function passkeyFor(User $user): int
    {
        return DB::table('passkeys')->insertGetId([
            'authenticatable_id' => $user->id,
            'name' => 'Laptop',
            'credential_id' => 'credential',
            'data' => '{}',
        ]);
    }
}
