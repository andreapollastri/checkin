# Examples

Every example does the same three things: **register** the application on Checkin, **paste** what Checkin prints in its `.env`, **give out the roles**. Checkin is at `https://checkin.example.com` here, each application at its own name. Every one of them was run for real before it was written down.

| Application | How it connects | Redirect URI | Launch URL |
| :--- | :--- | :--- | :--- |
| [Boogle](#boogle), [Studio](#studio), [IndieStats](#indiestats), [Newsletter](#newsletter), [Johnny](#johnny), [Hackly](#hackly), [Hub](#hub) | built in | `/auth/sso/checkin/callback` | `/auth/sso/checkin` |
| [A Laravel application](#a-laravel-application), [a Filament panel](#a-filament-panel) | the [checkin-client](https://github.com/andreapollastri/checkin-client) package | `/auth/checkin/callback` | `/auth/checkin/redirect` |
| [Grafana](#grafana) and other tools | OpenID Connect | the one the tool documents | the one the tool documents |

![The launcher of Checkin with nine applications: Boogle, Grafana, Hackly, Hub, IndieStats, Johnny, Newsletter, a shop and Studio](img/shots/connect-launcher-1080.webp)

## Boogle

Exceptions and uptime. Administrators see everything, members their projects.

**1. Register it**, on the server of Checkin:

```bash
php artisan checkin:client Boogle \
    --redirect=https://boogle.example.com/auth/sso/checkin/callback \
    --launch=https://boogle.example.com/auth/sso/checkin
```

It prints the lines for the `.env` of Boogle. The secret is shown once.

**2. Paste them** in the `.env` of Boogle, and add the last three:

```dotenv
SSO_OIDC_SLUG=checkin
SSO_OIDC_NAME=Checkin
SSO_OIDC_ISSUER=https://checkin.example.com
SSO_OIDC_CLIENT_ID=9f2c4a1e-…
SSO_OIDC_CLIENT_SECRET=n3W8x…
SSO_OIDC_SCOPES="openid profile email roles"
SSO_OIDC_ROLE_CLAIM=roles

SSO_OIDC_ROLE_MAP="admin=admin,member=member"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

`SSO_OIDC_SYNC_ROLES` applies the roles at every sign-in, `SSO_OIDC_CREATE_USERS` makes the account of whoever comes for the first time. Without the second one only people who already have an account in Boogle get in. In production, finish with `php artisan config:cache`.

**3. Give out the roles** on Checkin, *Administration → Applications → Boogle*: tick who may sign in, write `member` in *Default roles* and `admin` beside the administrators.

**4. Check it**: open Boogle from the launcher. You are in, and *Administration → Single sign-on* says how many people signed in.

![Boogle, Administration, Single sign-on: Checkin enabled, set in the environment, with the callback address to register](img/shots/connect-boogle-1080.webp)

> Prefer the browser to `.env`? In Boogle, *Administration → Single sign-on → Add a provider → Checkin* takes the same values. Use one way or the other, not both.

## Studio

Projects and workspaces with AI agents. Four roles, so it is worth deciding who is what before the first sign-in.

```bash
php artisan checkin:client Studio \
    --redirect=https://studio.example.com/auth/sso/checkin/callback \
    --launch=https://studio.example.com/auth/sso/checkin
```

In the `.env` of Studio, the lines Checkin prints and:

```dotenv
SSO_OIDC_ROLE_MAP="admin=admin,pm=pm,dev=dev,client=client"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

On Checkin, *Default roles* `dev`; then, person by person, `admin`, `pm` or `client`. A customer who follows one project gets `client`: change it on Checkin and Studio follows at their next sign-in.

## IndieStats

Web analytics. `admin` sees every site, `base` only the ones assigned.

```bash
php artisan checkin:client IndieStats \
    --redirect=https://stats.example.com/auth/sso/checkin/callback \
    --launch=https://stats.example.com/auth/sso/checkin
```

```dotenv
SSO_OIDC_ROLE_MAP="admin=admin,base=base"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

*Default roles* on Checkin: `base`.

## Newsletter

Campaigns and lists. Its roles have **names with a capital letter**, and the map must write them that way:

```bash
php artisan checkin:client Newsletter \
    --redirect=https://news.example.com/auth/sso/checkin/callback \
    --launch=https://news.example.com/auth/sso/checkin
```

```dotenv
SSO_OIDC_ROLE_MAP="admin=Administrator,manager=Manager,editor=Editor,analyst=Analyst"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

*Default roles* on Checkin: `editor`, or `analyst` for people who only read the numbers.

## Johnny

S3 storage with a panel. The lines go in the `.env` of the panel.

```bash
php artisan checkin:client Johnny \
    --redirect=https://storage.example.com/auth/sso/checkin/callback \
    --launch=https://storage.example.com/auth/sso/checkin
```

```dotenv
SSO_OIDC_ROLE_MAP="admin=admin,user=user"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

*Default roles* on Checkin: `user`.

## Hackly

Security scans. It has **no roles**: whoever signs in administers it. So the list of people on Checkin is the only door, and the application must stay on *Assigned people only*, as `checkin:client` leaves it without `--everyone`.

```bash
php artisan checkin:client Hackly \
    --redirect=https://hackly.example.com/auth/sso/checkin/callback \
    --launch=https://hackly.example.com/auth/sso/checkin
```

```dotenv
SSO_OIDC_CREATE_USERS=true
```

Remove a person from the list and Checkin refuses their next sign-in.

## Hub

Git, pipelines and packages. Administrators look after the server, its people and its updates; what a member does in each project is decided in Hub. Built in from the version after 1.0.0.

```bash
php artisan checkin:client Hub \
    --redirect=https://hub.example.com/auth/sso/checkin/callback \
    --launch=https://hub.example.com/auth/sso/checkin
```

In Hub, *Single sign-on → Add provider → Checkin* takes the address of Checkin, the client id and the secret. Turn on *Make an account for who has none*, and *Follow it at every sign-in* under the rules. Or, in its `.env` (`/opt/hub/app/.env` on a server made by the installer), after the printed lines:

```dotenv
SSO_OIDC_ROLE_MAP="admin=admin,member=member"
SSO_OIDC_SYNC_ROLES=true
SSO_OIDC_CREATE_USERS=true
```

and then `sudo hub-admin artisan optimize`.

*Default roles* on Checkin: `member`. A new account is in no project until somebody adds it; an invitation of Hub brings its projects, and is accepted with Checkin too.

![The sign-in page of Hub: Continue with Checkin, and the form with the password under it](img/shots/connect-hub-1080.webp)

Hub asks who you are again before its tokens, its people and its backups. For whoever came from Checkin, Checkin asks, unless it did in the last three hours.

> Taking a person off the list closes the browser to them at the next sign-in, not Git: their access tokens and SSH keys go on working. Suspend them in Hub too, under *People*.

## A Laravel application

An application without single sign-on of its own takes the client package. With Blade, Livewire, Breeze or Jetstream it is a few lines.

**1. Register it**, on the server of Checkin:

```bash
php artisan checkin:client Shop \
    --redirect=https://shop.example.com/auth/checkin/callback \
    --launch=https://shop.example.com/auth/checkin/redirect
```

**2. Install the package** in the application, with what Checkin printed. The last line is only for who uses the [roles](#the-roles):

```bash
composer require andreapollastri/checkin-client
php artisan checkin:install
php artisan migrate
```

```dotenv
CHECKIN_URL=https://checkin.example.com
CHECKIN_CLIENT_ID=4b7e19d2-…
CHECKIN_CLIENT_SECRET=Qz81m…
CHECKIN_SCOPES="openid profile email roles"
```

**3. The button**, in the sign-in page:

```blade
<x-checkin-button class="rounded-lg border px-4 py-2" />

@error('checkin')
    <p class="text-sm text-red-600">{{ $message }}</p>
@enderror
```

The button shows only when `CHECKIN_URL` and `CHECKIN_CLIENT_ID` are set, so the same code runs where Checkin is not there. People with an account are recognised by their verified email; `CHECKIN_AUTO_CREATE_USERS=false` keeps everyone else out.

**4. Check it** with `php artisan checkin:status`, then sign in.

### With Inertia and React

The controller tells the page whether to show the button, in `AuthenticatedSessionController::create()`:

```php
'checkin' => \Checkin\Facade::isEnabled() ? \Checkin\Facade::label() : null,
```

and `resources/js/pages/auth/login.tsx` draws it, with the reason when a sign-in fails. It is a plain link, not an Inertia one, because it leaves the application. Add `checkin: string | null` to the props of the page and `usePage` to the import of `@inertiajs/react`:

```tsx
const { errors: pageErrors } = usePage().props;

{checkin && (
    <Button variant="outline" className="w-full" asChild>
        <a href={route('checkin.redirect')}>{checkin}</a>
    </Button>
)}
<InputError message={pageErrors.checkin} />
```

### The roles

`$identity->roles()` holds what Checkin says about the person. For an application with an `is_admin` column, `app/Auth/CheckinUserResolver.php` writes it at every sign-in:

```php
namespace App\Auth;

use Checkin\Oidc\Identity;
use Checkin\UserResolver;
use Illuminate\Contracts\Auth\Authenticatable;

class CheckinUserResolver extends UserResolver
{
    public function resolve(Identity $identity): Authenticatable
    {
        $user = parent::resolve($identity);
        $admin = in_array('admin', $identity->roles(), true);
        $user->forceFill(['is_admin' => $admin])->save();

        return $user;
    }
}
```

In `config/checkin.php`, under `user`: `'resolver' => App\Auth\CheckinUserResolver::class`.

### Pages that ask for the password again

Whoever comes from Checkin may have no password in the application, and would stop in front of `password.confirm`. A listener in `app/Listeners/EnterWithCheckin.php` counts the sign-in as the confirmation:

```php
namespace App\Listeners;

use Checkin\Events\LoggedIn;

class EnterWithCheckin
{
    public function handle(LoggedIn $event): void
    {
        session()->passwordConfirmed();
    }
}
```

## A Filament panel

One line in the panel provider:

```php
use Checkin\Filament\CheckinPlugin;

return $panel
    ->login()
    ->plugin(CheckinPlugin::make());
```

People return to the panel after signing in. For the launcher, name the panel in the launch URL:

```bash
php artisan checkin:client Shop \
    --redirect=https://shop.example.com/auth/checkin/callback \
    --launch="https://shop.example.com/auth/checkin/redirect?panel=admin"
```

`FilamentUser::canAccessPanel()` still decides who may open the panel.

![The sign-in page of a Filament panel with the Continue with Checkin button under the form](img/shots/connect-filament-1080.webp)

## Grafana

Any tool that speaks OpenID Connect works the same way: a redirect URI, the endpoints, the roles. For Grafana:

```bash
php artisan checkin:client Grafana \
    --redirect=https://grafana.example.com/login/generic_oauth \
    --launch=https://grafana.example.com/login/generic_oauth
```

In `grafana.ini`, with the client id and the secret that Checkin printed:

```ini
[server]
root_url = https://grafana.example.com/

[auth.generic_oauth]
enabled = true
name = Checkin
client_id = 7c0d5b3a-…
client_secret = t5Yk2…
scopes = openid profile email roles
auth_url = https://checkin.example.com/oauth/authorize
token_url = https://checkin.example.com/oauth/token
api_url = https://checkin.example.com/oauth/userinfo
use_pkce = true
login_attribute_path = preferred_username
role_attribute_path = contains(roles[*], 'admin') && 'Admin' || 'Viewer'
```

Whoever has `admin` on Checkin is an Admin of Grafana, everyone else a Viewer. For Portainer, Gitea, Nextcloud and the others, start from the [settings every client asks for](integration.md#third-party-openid-connect-clients).

## When it does not work

| What you see | Why, and what to do |
| :--- | :--- |
| Checkin answers `{"error":"invalid_client"}` | The redirect URI is not the registered one, letter by letter: `https`, the host, no slash at the end. In a product of the family, `SSO_OIDC_SLUG=checkin` is missing and the callback became `/auth/sso/sso/callback`. The application may also be *Disabled* on Checkin |
| *You cannot use Boogle* | The person is not assigned: *Administration → Applications →* the application, or give it to everyone |
| *There is no account for this email address* | The product does not create accounts: `SSO_OIDC_CREATE_USERS=true`, or create the person there first |
| Signed in, with the wrong role | The scope `roles` is missing, the value on Checkin is not in the map, or `SSO_OIDC_SYNC_ROLES` is off and the account was already there. The last administrator of a product is never demoted |
| No button on the sign-in page | The `.env` changed but the configuration is cached: `php artisan config:cache`. With the package, `php artisan checkin:status` says what is missing |
| *A user with this e-mail address already exists here* | The account in the application is linked to another person on Checkin, or the e-mail is not verified on Checkin |
