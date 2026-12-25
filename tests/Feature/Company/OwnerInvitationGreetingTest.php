<?php

use App\Services\Onboarding\OwnerInvitationService;

it('greets a doctor by title and surname, and anyone else by first name', function (string $name, string $expected) {
    expect(OwnerInvitationService::greetingName($name))->toBe($expected);
})->with([
    'doctor' => ['Dr Harshil Mehta', 'Dr Harshil'],
    'doctor with a full stop' => ['Dr. Priya Shah', 'Dr. Priya'],
    'no title' => ['Harshil Mehta', 'Harshil'],
    'a title and nothing else' => ['Dr', 'Dr'],
    'blank' => ['  ', 'there'],
]);
