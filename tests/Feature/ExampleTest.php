<?php

it('sends the site root to the company sign-in', function () {
    $this->get('/')->assertRedirect(route('company.login'));
});
