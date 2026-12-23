@props(['nonce' => null])

@php
    $serverUrl = rtrim((string) config('reducates-account-sso.server.base_url'), '/');
@endphp

@if (config('reducates-account-sso.launcher.enabled', true) && $serverUrl !== '' && auth()->check() && Route::has('reducates-account.launcher'))
    <div {{ $attributes->merge(['style' => 'width:40px;height:40px;flex-shrink:0']) }} wire:ignore>
        <script src="{{ $serverUrl.'/'.ltrim((string) config('reducates-account-sso.launcher.script_path', '/launcher/launcher.js'), '/') }}" defer @if ($nonce) nonce="{{ $nonce }}" @endif></script>
        <reducates-launcher src="{{ route('reducates-account.launcher', [], false) }}"></reducates-launcher>
    </div>
@endif
