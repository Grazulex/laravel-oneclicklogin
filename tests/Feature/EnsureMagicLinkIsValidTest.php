<?php

declare(strict_types=1);

use Grazulex\OneClickLogin\Http\Middleware\EnsureMagicLinkIsValid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Route::middleware(['web', EnsureMagicLinkIsValid::class])->get('/protected', fn () => 'protected content');
});

it('redirects when the token query parameter is an array', function (): void {
    $this->get('/protected?token[]=abc')
        ->assertRedirect('/login?invalid=1')
        ->assertSessionHas('error', 'No magic link token provided');
});

it('redirects when the token is missing or invalid', function (): void {
    $this->get('/protected')->assertRedirect('/login?invalid=1');
    $this->get('/protected?token=invalid')->assertRedirect('/login?invalid=1')->assertSessionHas('error', 'Invalid magic link');
});
