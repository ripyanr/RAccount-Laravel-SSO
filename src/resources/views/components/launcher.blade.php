@props(['nonce' => null])

@php
    $serverUrl = rtrim((string) config('raccount-sso.server.base_url'), '/');
@endphp

@if (config('raccount-sso.launcher.enabled', true) && $serverUrl !== '' && auth()->check() && Route::has('raccount.launcher'))
    <div {{ $attributes->merge(['style' => 'width:40px;height:40px;flex-shrink:0']) }} wire:ignore>
        <script src="{{ $serverUrl.'/'.ltrim((string) config('raccount-sso.launcher.script_path', '/launcher/launcher.js'), '/') }}" defer @if ($nonce) nonce="{{ $nonce }}" @endif></script>
        <reducates-launcher src="{{ route('raccount.launcher', [], false) }}"></reducates-launcher>
    </div>
@endif
