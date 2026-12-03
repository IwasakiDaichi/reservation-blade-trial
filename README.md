<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Local development and signature uploads

After installing the project dependencies and configuring your local `.env`, start the app with:

```bash
composer run serve-with-uploads
```

This starts the local PHP server with a writable temporary upload directory, a 12 MB per-file limit, and a 48 MB request limit. No `php.ini` edits are needed for this local server. Press `Ctrl+C` to stop it.

You can also run `php artisan serve` if your PHP CLI configuration already has suitable upload limits and a writable `upload_tmp_dir`. The project's `public/.user.ini` settings apply to CGI/FastCGI servers, but not to `php artisan serve`.

If port 8000 is already in use, choose another port before starting the server:

```powershell
$env:SERVER_PORT = '8001'
composer run serve-with-uploads
```

For a hosted deployment, configure the PHP upload limits and temporary directory on the hosting server. Do not commit `.env`; each developer should configure their own environment.

## Initialize the CPDO administrator account

Set `CPDO_ADMIN_EMAIL` and a strong `CPDO_ADMIN_PASSWORD` of at least 12 characters in your local `.env`, configure the database, and run migrations before seeding:

```bash
php artisan db:seed --class="Database\Seeders\AdminUserSeeder"
```

The seeder creates a CPDO administrator for that email only when no account with the email already exists. Running it again does not replace an existing account or change its password. The seeder reads these values through Laravel configuration, so it also works when configuration is cached.

## Deploy a stakeholder demo to Render

The root `render.yaml` configures a free Docker web service and a Render PostgreSQL database. Push the repository to GitHub, create a Render Blueprint from it, and provide the requested environment values when prompted. Render maps the PostgreSQL resource's host, port, database, username, and password into the application's `DB_*` variables. Generate an application key locally with `php artisan key:generate --show`; do not commit `.env` or paste secrets into the repository. Once Render assigns the service URL, add `APP_URL` with that URL in the service's Environment settings.

Create two Supabase Storage buckets before deploying: a private bucket for uploaded files and signatures, and a public bucket for venue photos. Enter the S3-compatible Storage endpoint, credentials, and bucket values in Render's environment settings. Supabase is used only for file storage; application data, sessions, cache, and queued jobs use Render PostgreSQL. Existing files in local storage are not copied automatically; migrate any current signatures and venue photos to those buckets before switching the deployment to them.

The container applies migrations and runs the database seeders before Apache starts. Set `CPDO_ADMIN_EMAIL` and a strong `CPDO_ADMIN_PASSWORD` of at least 12 characters in Render. The seeder creates the administrator only if that email is not already in the database; it does not replace an existing account or reset its password on restart. The free Render service sleeps when idle and uses an ephemeral filesystem, so this setup is intended for review/demo use, not production.

### Configure Google OAuth on Render

In Google Cloud Console, configure the OAuth consent screen for the intended users, then create an OAuth 2.0 Client ID with the **Web application** application type. Add the Render service's exact HTTPS callback address to **Authorized redirect URIs**:

```text
https://<your-render-service>.onrender.com/auth/google/callback
```

Replace `<your-render-service>` with the service hostname assigned by Render (or use the custom domain if the service uses one). The application callback route is `/auth/google/callback`; it must match exactly, including HTTPS and the path. In the Render web service's **Environment** settings, set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` to the values from that Google OAuth client, and set `GOOGLE_REDIRECT_URI` to the same callback URL registered in Google Cloud Console. `render.yaml` declares these values with `sync: false`, so credentials are entered in Render and are not stored in the repository. Keep the client secret private.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
