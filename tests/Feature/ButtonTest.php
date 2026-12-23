<?php

it('renders a link to the sso login route', function (): void {
    $this->withViewErrors([]);

    expect((string) $this->blade('<x-reducates-account::button />'))
        ->toContain('href="'.route('reducates-account.login').'"')
        ->toContain('Login with Reducates Account');
});

it('accepts a custom label and attributes', function (): void {
    $this->withViewErrors([]);

    expect((string) $this->blade('<x-reducates-account::button label="Masuk via Reducates Account" class="btn" />'))
        ->toContain('Masuk via Reducates Account')
        ->toContain('class="btn"');
});
