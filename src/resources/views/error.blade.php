<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign-in Error &middot; {{ $providerName }}</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #475569;
            --accent: #0f172a;
            --accent-text: #ffffff;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0f172a;
                --surface: #1e293b;
                --border: #334155;
                --text: #f8fafc;
                --muted: #cbd5e1;
                --accent: #f8fafc;
                --accent-text: #0f172a;
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: var(--bg);
            color: var(--text);
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            line-height: 1.5;
        }

        main {
            width: 100%;
            max-width: 28rem;
            padding: 2rem;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 0.75rem;
        }

        .eyebrow {
            margin: 0 0 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--muted);
        }

        h1 {
            margin: 0 0 0.75rem;
            font-size: 1.25rem;
            font-weight: 600;
            letter-spacing: -0.01em;
        }

        p.message {
            margin: 0 0 1.5rem;
            color: var(--muted);
            font-size: 0.9375rem;
            word-break: break-word;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        a.button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.625rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
            font-weight: 500;
            text-decoration: none;
            border: 1px solid var(--border);
            color: var(--text);
            background: transparent;
        }

        a.button.primary {
            border-color: var(--accent);
            background: var(--accent);
            color: var(--accent-text);
        }

        a.button:focus-visible {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }
    </style>
</head>
<body>
    <main role="alert">
        <p class="eyebrow">{{ $providerName }}</p>
        <h1>Unable to sign in</h1>
        <p class="message">{{ $message ?? "We could not complete your sign-in with {$providerName}. Please try again." }}</p>
        <div class="actions">
            <a class="button primary" href="{{ $retryUrl }}">Try again</a>
            @if ($accountUrl !== null)
                <a class="button" href="{{ $accountUrl }}">Open {{ $providerName }}</a>
            @endif
        </div>
    </main>
</body>
</html>
