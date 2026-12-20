<?php

namespace App\Support;

/**
 * Chapter 9 - checks that the running configuration is safe for a release.
 * Used by `php artisan security:check` and by the tests.
 */
class SecurityAudit
{
    // $connection lets the tests judge a MySQL setup while PHPUnit itself stays on SQLite.
    public function __construct(private ?string $connection = null)
    {
    }

    /** @return array<int, array{name:string, ok:bool, detail:string}> */
    public function run(): array
    {
        $db = $this->connection ?? config('database.default');
        $dbUser = (string) config("database.connections.$db.username");

        return [
            $this->check('APP_ENV is production', config('app.env') === 'production', 'APP_ENV=' . config('app.env')),
            $this->check('APP_DEBUG is false', config('app.debug') === false, 'APP_DEBUG=' . (config('app.debug') ? 'true' : 'false')),
            $this->check('APP_KEY is set', strlen((string) config('app.key')) >= 20, 'run php artisan key:generate'),
            $this->check('APP_URL uses https', str_starts_with((string) config('app.url'), 'https://'), 'APP_URL=' . config('app.url')),
            $this->check('Session cookie is Secure', config('session.secure') === true, 'SESSION_SECURE_COOKIE=true'),
            $this->check('Session cookie is HttpOnly', config('session.http_only') === true, 'SESSION_HTTP_ONLY=true'),
            $this->check('Session cookie SameSite is lax or strict', in_array(config('session.same_site'), ['lax', 'strict'], true), 'SESSION_SAME_SITE=lax'),
            $this->check('Session lifetime is 120 minutes or less', (int) config('session.lifetime') <= 120, 'SESSION_LIFETIME=' . config('session.lifetime')),
            $this->check('API tokens expire', config('sanctum.expiration') !== null, 'config/sanctum.php: expiration => 60 * 24 * 7'),
            $this->check('Database account is not root', $dbUser !== '' && $dbUser !== 'root', "DB_USERNAME=$dbUser"),
            $this->check('Database password is not empty', (string) config("database.connections.$db.password") !== '' || $db === 'sqlite', 'DB_PASSWORD is empty'),
        ];
    }

    private function check(string $name, bool $ok, string $detail): array
    {
        return ['name' => $name, 'ok' => $ok, 'detail' => $detail];
    }
}
