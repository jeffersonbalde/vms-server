<?php

namespace App\Enums;

use App\Models\User;

/**
 * The reports that can be previewed and copied into a spreadsheet.
 */
enum Report: string
{
    case VoterList = 'voters';
    case GroupByBarangay = 'groups';
    case VisitProgress = 'visits';
    case GovernmentPrograms = 'programs';
    case ElectoralProfile = 'profile';
    case DistrictSummary = 'districts';

    public function title(): string
    {
        return match ($this) {
            self::VoterList => 'Voter list',
            self::GroupByBarangay => 'Group by barangay',
            self::VisitProgress => 'Visit progress',
            self::GovernmentPrograms => 'Government programs',
            self::ElectoralProfile => 'Electoral profile',
            self::DistrictSummary => 'District summary',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::VoterList => 'All voter records with complete details',
            self::GroupByBarangay => 'Voters in each group for every barangay',
            self::VisitProgress => 'Visited and pending voters for every barangay',
            self::GovernmentPrograms => 'Program beneficiaries for every barangay',
            self::ElectoralProfile => 'Official figures for every city and municipality',
            self::DistrictSummary => 'Totals for every district',
        };
    }

    /**
     * Whether a municipality or barangay can be chosen. The official figures
     * are only known for whole municipalities.
     */
    public function usesArea(): bool
    {
        return $this !== self::ElectoralProfile && $this !== self::DistrictSummary;
    }

    /**
     * The official figures cover whole municipalities and districts, so they
     * are only offered to accounts whose area covers at least that much.
     */
    public function isAvailableTo(User $user): bool
    {
        return match ($this) {
            self::ElectoralProfile => in_array($user->role, [UserRole::Administrator, UserRole::ProvincialCoordinator, UserRole::DistrictCoordinator, UserRole::MunicipalCoordinator], true),
            self::DistrictSummary => in_array($user->role, [UserRole::Administrator, UserRole::ProvincialCoordinator, UserRole::DistrictCoordinator], true),
            default => true,
        };
    }

    /**
     * @return list<self>
     */
    public static function availableTo(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $report): bool => $report->isAvailableTo($user)));
    }
}
