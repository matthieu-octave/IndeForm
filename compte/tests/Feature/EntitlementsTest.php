<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Entitlements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EntitlementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_studio_requires_pilot_except_for_internal_accounts(): void
    {
        $customer = User::factory()->create();
        try {
            Entitlements::grant($customer->currentWorkspace, 'studio');
            $this->fail('Studio sans Pilot aurait dû être refusé');
        } catch (ValidationException) {
        }

        Entitlements::grant($customer->currentWorkspace, 'pilot');
        $this->assertTrue(Entitlements::grant($customer->currentWorkspace, 'studio')->grantsAccess());

        $internal = User::factory()->create(['account_type' => 'internal']);
        $this->assertTrue(Entitlements::grant($internal->currentWorkspace, 'studio')->grantsAccess());
    }

    public function test_expired_access_goes_to_read_only_then_suspended(): void
    {
        $user = User::factory()->create();
        $row = Entitlements::grant($user->currentWorkspace, 'pilot', 'trial', 'trial', now()->subMinute());
        $unlimited = Entitlements::grant($user->currentWorkspace, 'studio');

        $this->assertSame(['grace' => 1, 'suspended' => 0], Entitlements::expire());
        $row->refresh();
        $this->assertSame('grace', $row->status);
        $this->assertTrue($row->grantsAccess());
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $row->ends_at->timestamp, 5);

        $this->travel(31)->days();
        Entitlements::expire();
        $this->assertSame('suspended', $row->fresh()->status);
        $this->assertSame('active', $unlimited->fresh()->status);
    }
}
