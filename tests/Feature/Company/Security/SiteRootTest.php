<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the site root sends visitors to the Company sign-in, not the framework welcome page', function () {
    $this->get('/')->assertRedirect(route('company.login'));
});
