<?php

namespace App\Enums;

enum UserRole: string
{
    case Administrator = 'administrator';
    case ProvincialCoordinator = 'provincial_coordinator';
    case DistrictCoordinator = 'district_coordinator';
    case MunicipalCoordinator = 'municipal_coordinator';
    case BarangayCoordinator = 'barangay_coordinator';
    case PurokPresident = 'purok_president';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrator',
            self::ProvincialCoordinator => 'Provincial Coordinator',
            self::DistrictCoordinator => 'District Coordinator',
            self::MunicipalCoordinator => 'Municipal Coordinator',
            self::BarangayCoordinator => 'Barangay Coordinator',
            self::PurokPresident => 'Purok President',
        };
    }
}
