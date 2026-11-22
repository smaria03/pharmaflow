<?php

declare(strict_types=1);

/**
 * Global helper functions, loaded by src/bootstrap.php (and by Composer's autoloader in tests).
 * Kept free of business rules: escaping, links, CSRF, flash messages, time formatting, rendering.
 */

const APP_TIMEZONE = 'Europe/Lisbon';
const CSRF_FIELD = 'csrf_token';
const FLASH_TYPES = ['success', 'error', 'info'];

/** Stores the configuration array (called once by bootstrap.php). */
function config_set(array $config): void
{
    $GLOBALS['__pharmaflow_config'] = $config;
}

/** Reads a config value by dot path, e.g. config('db.dsn'). */
function config(string $key, mixed $default = null): mixed
{
    $value = $GLOBALS['__pharmaflow_config'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Escapes a value for HTML output (text and attribute context). */
function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Builds an app URL from base_url, e.g. url('/ward/orders.php'). */
function url(string $path = ''): string
{
    $base = rtrim((string) config('base_url', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

/**
 * App path with GET parameters; null and '' values are left out, so there is never a bare "?".
 * @param array<string, string|int|null> $query
 */
function path_with_query(string $path, array $query): string
{
    $query = array_filter($query, static fn (string|int|null $value): bool => $value !== null && $value !== '');
    return $path . ($query === [] ? '' : '?' . http_build_query($query));
}

/** @param array<string, string|int|null> $query */
function with_query(string $path, array $query): string
{
    return url(path_with_query($path, $query));
}

/**
 * A database id from request input: a positive whole number within PostgreSQL's INTEGER range
 * (1..2147483647), written as plain digits. Anything else gives null, so a huge or malformed id
 * is treated as "not found" instead of reaching the database and failing with HTTP 500.
 */
function parse_id(mixed $value): ?int
{
    if (is_int($value)) {
        return $value >= 1 && $value <= 2147483647 ? $value : null;
    }
    if (!is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/D', $value) !== 1) {
        return null;
    }
    $id = (int) $value;
    return $id <= 2147483647 ? $id : null;
}

/** Version of a polled fragment (NF1): poll.js swaps the HTML only when this changes. */
function fragment_version(string $html): string
{
    return sha1($html);
}

/** Redirects to an app path (always inside the app, never to an external URL) and stops. */
function redirect(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

/** Returns the session's CSRF token, creating it on first use. */
function csrf_token(): string
{
    if (empty($_SESSION[CSRF_FIELD]) || !is_string($_SESSION[CSRF_FIELD])) {
        $_SESSION[CSRF_FIELD] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_FIELD];
}

/** Hidden input carrying the CSRF token; put it in every POST form. */
function csrf_field(): string
{
    return '<input type="hidden" name="' . CSRF_FIELD . '" value="' . e(csrf_token()) . '">';
}

/** Whether the submitted token matches the session token. */
function csrf_valid(mixed $submitted): bool
{
    $expected = $_SESSION[CSRF_FIELD] ?? null;
    return is_string($expected) && $expected !== ''
        && is_string($submitted) && hash_equals($expected, $submitted);
}

/** Call at the start of every POST handler. On a bad token: HTTP 400 and a friendly page, then stop. */
function csrf_check(): void
{
    if (csrf_valid($_POST[CSRF_FIELD] ?? null)) {
        return;
    }
    http_response_code(400);
    render('error', [
        'title'   => 'Form expired',
        'heading' => 'This form has expired',
        'message' => 'Go back, reload the page and try again.',
    ]);
    exit;
}

/** Queues a message shown once on the next rendered page. Type: success, error or info. */
function flash(string $type, string $message): void
{
    if (!in_array($type, FLASH_TYPES, true)) {
        throw new InvalidArgumentException("Unknown flash type: $type");
    }
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Returns and clears the queued flash messages. */
function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($messages) ? $messages : [];
}

/**
 * A moment as people say it, in Europe/Lisbon (NF8, UX review #33): always with the day.
 * Labels and lists: "Today 15:00", "Yesterday 21:40", "20 Nov 09:15", "20 Nov 2025 09:15" (another year).
 * Inside a sentence ($inSentence): "today at 15:00", "yesterday at 21:40", "on 20 Nov at 09:15".
 * $now is for tests. Use time_tag() in templates: it wraps this in <time> with the full date as a title.
 */
function format_time(DateTimeInterface|string $time, ?DateTimeInterface $now = null, bool $inSentence = false): string
{
    $zone = new DateTimeZone(APP_TIMEZONE);
    $moment = is_string($time) ? new DateTimeImmutable($time) : DateTimeImmutable::createFromInterface($time);
    $moment = $moment->setTimezone($zone);
    $today = DateTimeImmutable::createFromInterface($now ?? new DateTimeImmutable())->setTimezone($zone);
    $clock = $moment->format('H:i');

    $day = match ($moment->format('Y-m-d')) {
        $today->format('Y-m-d')                    => 'today',
        $today->modify('-1 day')->format('Y-m-d') => 'yesterday',
        default                                    => null,
    };
    if ($day !== null) {
        return $inSentence ? "$day at $clock" : ucfirst($day) . " $clock";
    }
    $date = $moment->format($moment->format('Y') === $today->format('Y') ? 'j M' : 'j M Y');
    return $inSentence ? "on $date at $clock" : "$date $clock";
}

/**
 * format_time() as HTML: <time datetime="ISO 8601" title="Sunday 22 November 2026, 15:00">Today 15:00</time>.
 * Already escaped; print it as is.
 */
function time_tag(DateTimeInterface|string $time, bool $inSentence = false, ?DateTimeInterface $now = null): string
{
    $moment = (is_string($time) ? new DateTimeImmutable($time) : DateTimeImmutable::createFromInterface($time))
        ->setTimezone(new DateTimeZone(APP_TIMEZONE));
    return '<time datetime="' . e($moment->format('c')) . '" title="' . e($moment->format('l j F Y, H:i')) . '">'
        . e(format_time($moment, $now, $inSentence)) . '</time>';
}

/**
 * Renders templates/<template>.php inside templates/layout.php.
 * $data keys become variables in the template. Pass 'user' (a PharmaFlow\Model\User) on signed-in
 * pages: the layout builds the top bar (area, username) and the role's navigation from it.
 */
function render(string $template, array $data = []): void
{
    if (!preg_match('#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $template)) {
        throw new InvalidArgumentException("Invalid template name: $template");
    }
    $dir = dirname(__DIR__) . '/templates';
    $content = render_to_string("$dir/$template.php", $data);
    echo render_to_string("$dir/layout.php", [
        'title'   => $data['title'] ?? 'PharmaFlow',
        'user'    => $data['user'] ?? null,
        'content' => $content,
    ]);
}

/** Renders templates/partials/<name>.php with $data and returns the HTML (for use inside templates). */
function partial(string $name, array $data = []): string
{
    if (!preg_match('#^[a-z0-9_-]+$#', $name)) {
        throw new InvalidArgumentException("Invalid partial name: $name");
    }
    return render_to_string(dirname(__DIR__) . "/templates/partials/$name.php", $data);
}

/** Includes a PHP template file with $data as local variables and returns its output. */
function render_to_string(string $__file, array $__data): string
{
    extract($__data, EXTR_SKIP);
    ob_start();
    try {
        require $__file;
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
}
