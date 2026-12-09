<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\UpdateVoterRequest;
use App\Services\VoterRecord;

/**
 * A record changed from the app. The rules are the website's, but the phone
 * sends only what was changed on it, so a change made earlier without a signal
 * does not undo newer work on the website. The phone never moves anyone.
 */
class EditVoterRequest extends UpdateVoterRequest
{
    protected function prepareForValidation(): void
    {
        $person = $this->route('person');
        $current = app(VoterRecord::class)->details($person)['form'];

        $this->merge([
            ...array_diff_key($current, $this->all()),
            'barangay_id' => $person->barangay_id,
            'purok' => $person->purok,
        ]);

        parent::prepareForValidation();
    }
}
