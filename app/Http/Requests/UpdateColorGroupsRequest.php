<?php

namespace App\Http\Requests;

use App\Enums\Affiliation;
use App\Services\AffiliationLevels;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdateColorGroupsRequest extends FormRequest
{
    public const NAME_LIMIT = 20;

    protected function prepareForValidation(): void
    {
        $groups = $this->input('groups');

        if (! is_array($groups)) {
            return;
        }

        $this->merge(['groups' => array_map(function (mixed $group): mixed {
            if (! is_array($group)) {
                return $group;
            }

            if (is_string($group['name'] ?? null)) {
                $group['name'] = Str::squish($group['name']);
            }

            if (is_string($group['color'] ?? null)) {
                $group['color'] = strtolower(trim($group['color']));
            }

            return $group;
        }, $groups)]);
    }

    /**
     * A name starts with a letter or a number, so it can never turn into a
     * formula when a list is pasted into a spreadsheet.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'groups' => ['required', 'array', 'list', 'min:'.AffiliationLevels::MIN_GROUPS, 'max:'.Affiliation::MAX_GROUPS],
            'groups.*' => ['required', 'array:slot,name,color'],
            'groups.*.slot' => ['nullable', 'integer', 'min:0', 'max:'.(Affiliation::MAX_GROUPS - 1)],
            'groups.*.name' => ['required', 'string', 'max:'.self::NAME_LIMIT, 'regex:/^[\pL\pN]/u'],
            'groups.*.color' => ['required', 'string', 'regex:/^#[0-9a-f]{6}$/'],
            'moves' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'groups.min' => 'At least :min groups are needed.',
            'groups.max' => 'There can be up to :max groups.',
            'groups.*.name.required' => 'Give the group a name.',
            'groups.*.name.max' => 'A name can have up to :max characters.',
            'groups.*.name.regex' => 'A name has to start with a letter or a number.',
            'groups.*.color.regex' => 'Choose a color.',
        ];
    }

    /**
     * Groups are told apart by name and by color, and only a group that
     * exists can be kept or given voters.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(AffiliationLevels $levels): array
    {
        return [function (Validator $validator) use ($levels): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $groups = $this->input('groups');
            $existing = array_column($levels->choices(), 'slot');
            $neutral = mb_strtolower($levels->neutral()['name']);
            $seen = ['slot' => [], 'name' => [], 'color' => []];

            foreach ($groups as $index => $group) {
                $slot = $group['slot'] ?? null;

                if ($slot !== null && (! in_array((int) $slot, $existing, true) || in_array((int) $slot, $seen['slot'], true))) {
                    $validator->errors()->add("groups.{$index}.slot", 'That group is not known.');
                }

                $name = mb_strtolower($group['name']);

                if ($name === $neutral) {
                    $validator->errors()->add("groups.{$index}.name", 'That name belongs to the neutral group.');
                } elseif (in_array($name, $seen['name'], true)) {
                    $validator->errors()->add("groups.{$index}.name", 'Every group needs its own name.');
                }

                if (in_array($group['color'], $seen['color'], true)) {
                    $validator->errors()->add("groups.{$index}.color", 'Every group needs its own color.');
                }

                $seen['slot'][] = $slot === null ? null : (int) $slot;
                $seen['name'][] = $name;
                $seen['color'][] = $group['color'];
            }

            $kept = array_filter($seen['slot'], fn (?int $slot): bool => $slot !== null);

            foreach ((array) $this->input('moves') as $from => $to) {
                if (in_array((int) $from, $kept, true) || ! in_array((int) $from, $existing, true)) {
                    $validator->errors()->add("moves.{$from}", 'That group is not being removed.');
                } elseif ($to !== null && $to !== 'neutral' && ! in_array((int) $to, $kept, true)) {
                    $validator->errors()->add("moves.{$from}", 'Choose a group that is kept.');
                }
            }
        }];
    }

    /**
     * The groups to keep, in order. A group with no slot is new.
     *
     * @return list<array{slot: int|null, name: string, color: string}>
     */
    public function groups(): array
    {
        return array_map(fn (array $group): array => [
            'slot' => isset($group['slot']) ? (int) $group['slot'] : null,
            'name' => $group['name'],
            'color' => $group['color'],
        ], $this->input('groups'));
    }

    /**
     * Where the voters of each removed group go: the slot, or null for neutral.
     *
     * @return array<int, int|null>
     */
    public function moves(): array
    {
        $moves = [];

        foreach ((array) $this->input('moves') as $from => $to) {
            $moves[(int) $from] = ($to === null || $to === 'neutral') ? null : (int) $to;
        }

        return $moves;
    }
}
