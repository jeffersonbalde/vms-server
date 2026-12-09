<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Barangay;
use App\Models\Municipality;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The area and view chosen on the dashboard, all carried in the address.
 */
class DashboardRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'district' => ['nullable', 'integer', 'in:1,2'],
            'municipality' => ['nullable', 'integer', Rule::exists('municipalities', 'id')],
            'barangay' => ['nullable', 'integer', Rule::exists('barangays', 'id')],
            'purok' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * The choices an account cannot change because its area settles them.
     *
     * @return array{district: bool, municipality: bool, barangay: bool, purok: bool}
     */
    public function locked(): array
    {
        $role = $this->user()->role;
        $purok = $role === UserRole::PurokPresident;
        $barangay = $purok || $role === UserRole::BarangayCoordinator;
        $municipality = $barangay || $role === UserRole::MunicipalCoordinator;

        return [
            'district' => $municipality || $role === UserRole::DistrictCoordinator,
            'municipality' => $municipality,
            'barangay' => $barangay,
            'purok' => $purok,
        ];
    }

    /**
     * A chosen barangay or municipality settles the levels above it, so the
     * three choices can never contradict each other. Choices outside the
     * account's area are replaced by the area itself.
     *
     * @return array{district: int|null, municipality: int|null, barangay: int|null, purok: string|null}
     */
    public function filters(): array
    {
        $number = fn (string $key): ?int => $this->filled($key) ? $this->integer($key) : null;
        $user = $this->user();
        $locked = $this->locked();

        // Each trip to the database is slow, so the barangay is read once and settles the levels above it.
        $barangay = $number('barangay') === null ? null : Barangay::query()->withinAreaOf($user)->find($number('barangay'));

        if ($locked['barangay']) {
            $barangay = match (true) {
                $user->barangay_id === null => null,
                $barangay?->getKey() === $user->barangay_id => $barangay,
                default => Barangay::query()->findOrFail($user->barangay_id),
            };
        }

        $municipality = $number('municipality');

        if ($barangay === null && ! $locked['municipality'] && $municipality !== null) {
            $inArea = Barangay::query()->withinAreaOf($user)->where('barangays.municipality_id', $municipality)->exists();
            $municipality = $inArea ? $municipality : null;
        }

        $municipality = match (true) {
            $barangay !== null => $barangay->municipality_id,
            $locked['municipality'] => $user->municipality_id,
            default => $municipality,
        };
        $district = match (true) {
            $municipality !== null => Municipality::query()->findOrFail($municipality)->district,
            $locked['district'] => $user->district,
            default => $number('district'),
        };
        $barangay = $barangay?->getKey();

        // A purok is only part of a chosen barangay.
        $purok = match (true) {
            $barangay === null => null,
            $locked['purok'] => $user->purok,
            default => $this->filled('purok') ? $this->string('purok')->toString() : null,
        };

        return [
            'district' => $district,
            'municipality' => $municipality,
            'barangay' => $barangay,
            'purok' => $purok,
        ];
    }
}
