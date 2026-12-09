<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\StoreVoterRequest;
use App\Models\Person;

/**
 * A person registered from the app. The rules are the website's, but the
 * address is always the president's own purok, whatever the phone sends.
 *
 * The phone names the new record itself, so that sending it again after a
 * lost signal never creates the person twice.
 */
class RegisterVoterRequest extends StoreVoterRequest
{
    private Person|false|null $saved = null;

    /** The record this phone already saved under the same name tag, if any. */
    public function alreadySaved(): ?Person
    {
        $this->saved ??= is_string($this->input('uuid'))
            ? Person::withTrashed()->where('uuid', $this->input('uuid'))->where('created_by', $this->user()->id)->first() ?? false
            : false;

        return $this->saved ?: null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->alreadySaved()) {
            return [];
        }

        return [...parent::rules(), 'uuid' => ['sometimes', 'uuid', 'unique:people,uuid']];
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return $this->alreadySaved() ? [] : parent::after();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['barangay_id' => $this->user()->barangay_id, 'purok' => $this->user()->purok]);

        parent::prepareForValidation();
    }
}
