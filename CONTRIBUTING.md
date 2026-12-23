# Contributing

Thanks for considering to contribute to `reducates-account/sdk`!

## Setting up locally

```bash
git clone https://github.com/ripyanr/reducates-account-sdk-laravel.git
cd reducates-account-sdk-laravel
composer install
composer test
```

## Guidelines

- Follow the existing code style (`composer format`, Laravel Pint preset).
- Add or update Pest tests for every change (`composer test`).
- Keep static analysis clean: `composer analyse` (Larastan level 6).
- Write commit messages using the Conventional Commits format.
- Security-relevant issues: do NOT open a public issue; contact the maintainers directly.
