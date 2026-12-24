<?php

namespace App\Tests\Tenancy;

use App\Tenancy\CompanyGroup;
use PHPUnit\Framework\TestCase;

/**
 * 07 — the group rule, without a database.
 *
 * A group is one HQ and the branches under it, **one level deep** (E11). Five
 * things must hold, and each is a way a group goes wrong in production:
 *
 *   • a business is never its own branch;
 *   • the parent must be an HQ — not a branch of somebody else, not an agency;
 *   • a branch never gets a second parent;
 *   • an HQ with branches of its own never becomes a branch (depth would be 2);
 *   • a closed business takes no part in a group.
 */
final class CompanyGroupTest extends TestCase
{
    /** @param array<string,mixed> $over */
    private function tenant(array $over = []): array
    {
        return $over + [
            'id' => 1,
            'tenant_key' => 'acme',
            'name' => 'Acme',
            'status' => 'active',
            'kind' => 'business',
            'parent_tenant_id' => null,
        ];
    }

    public function testABusinessIsNeverItsOwnBranch(): void
    {
        $acme = $this->tenant();

        self::assertSame(CompanyGroup::SELF, CompanyGroup::refusal($acme, $acme));
    }

    public function testAHqThatIsItselfABranchCannotLeadAGroup(): void
    {
        $child = $this->tenant(['id' => 2, 'tenant_key' => 'goruba']);
        $branchHq = $this->tenant(['id' => 3, 'parent_tenant_id' => 1]);

        self::assertSame(CompanyGroup::NOT_A_PARENT, CompanyGroup::refusal($child, $branchHq));
    }

    public function testAnAgencyNeverRunsAGroup(): void
    {
        $child = $this->tenant(['id' => 2]);
        $agency = $this->tenant(['id' => 4, 'kind' => 'agency']);

        self::assertSame(CompanyGroup::NOT_A_PARENT, CompanyGroup::refusal($child, $agency));
    }

    public function testABranchNeverGetsASecondParent(): void
    {
        $child = $this->tenant(['id' => 2, 'parent_tenant_id' => 1]);
        $otherHq = $this->tenant(['id' => 9]);

        self::assertSame(CompanyGroup::ALREADY_IN_GROUP, CompanyGroup::refusal($child, $otherHq));
    }

    public function testAHqWithBranchesNeverBecomesABranch(): void
    {
        $child = $this->tenant(['id' => 2]);
        $hq = $this->tenant(['id' => 9]);

        self::assertSame(CompanyGroup::HAS_CHILDREN, CompanyGroup::refusal($child, $hq, true));
    }

    public function testAClosedBusinessTakesNoPartInAGroup(): void
    {
        $child = $this->tenant(['id' => 2, 'status' => 'closed']);
        $hq = $this->tenant(['id' => 9]);

        self::assertSame(CompanyGroup::CLOSED, CompanyGroup::refusal($child, $hq));

        $child = $this->tenant(['id' => 2]);
        $hq = $this->tenant(['id' => 9, 'status' => 'closed']);

        self::assertSame(CompanyGroup::CLOSED, CompanyGroup::refusal($child, $hq));
    }

    public function testARegisteredHqNotLiveYetIsNotOfferedAsAParent(): void
    {
        $child = $this->tenant(['id' => 2]);

        self::assertSame(CompanyGroup::NOT_A_PARENT, CompanyGroup::refusal($child, $this->tenant(['id' => 9, 'status' => 'requested'])));
        self::assertSame(CompanyGroup::NOT_A_PARENT, CompanyGroup::refusal($child, $this->tenant(['id' => 9, 'status' => 'failed'])));
    }

    public function testAPlainBusinessCanBeAttachedToAPlainHq(): void
    {
        self::assertNull(CompanyGroup::refusal($this->tenant(['id' => 2]), $this->tenant(['id' => 9])));
    }

    public function testTheConsoleRoleOfATenant(): void
    {
        self::assertSame('branch', CompanyGroup::role($this->tenant(['parent_tenant_id' => 9]), 0));
        self::assertSame('hq', CompanyGroup::role($this->tenant(), 3));
        self::assertSame('solo', CompanyGroup::role($this->tenant(), 0));
    }
}
