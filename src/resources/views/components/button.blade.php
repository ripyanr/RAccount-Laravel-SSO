@props(['label' => null])

<a {{ $attributes }} href="{{ route('reducates-account.login') }}">{{ $label ?? config('reducates-account-sso.button_label', 'Login with Reducates Account') }}</a>
