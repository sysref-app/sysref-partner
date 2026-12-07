<?php

declare(strict_types=1);

/**
 * Client registry admin (password from .env.admin: SSO_ADMIN_PASSWORD).
 *
 * - Login with the shared password; list, add, and delete clients (no edit: delete and re-add).
 * - Every POST needs the session CSRF token; successful POST redirects back (PRG).
 * - Secrets are never rendered back; the list only shows that a secret is stored.
 */

require_once dirname(__DIR__) . '/config.php';

const SSO_ADMIN_MIN_PASSWORD_LENGTH = 12;

sso_send_security_headers();
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; "
    . "frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');

/**
 * Escapes a value for HTML output.
 */
function admin_e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Stops with a generic page; detail stays in the server log.
 */
function admin_die(string $logDetail, string $page, int $status): never
{
    error_log('[partner-sso-admin] ' . $logDetail);
    http_response_code($status);
    echo '<!doctype html><meta charset="utf-8"><title>SSO admin</title><p>' . admin_e($page) . '</p>';
    exit;
}

/**
 * Validates the add-client form.
 *
 * - env is staging or production (chosen before Sysref creates a client id).
 * - label / client_id / client_secret / redirect_uri are required.
 * - api_base_url / portal_sso_url are optional (blank = the .env pair for env).
 * - URLs must be https, or http on loopback.
 *
 * @param  array<string, mixed>  $post
 * @return array{values: array<string, string|null>, errors: list<string>}
 */
function admin_validate_client(array $post): array
{
    $field = static fn (string $key): string => is_string($post[$key] ?? null) ? trim($post[$key]) : '';

    $values = [
        'label' => $field('label'),
        'env' => strtolower($field('env')),
        'client_id' => $field('client_id'),
        'client_secret' => $field('client_secret'),
        'redirect_uri' => $field('redirect_uri'),
        'api_base_url' => $field('api_base_url'),
        'portal_sso_url' => $field('portal_sso_url'),
    ];
    $errors = [];

    if ('' === $values['label'] || strlen($values['label']) > 100) {
        $errors[] = 'Label is required (max 100 chars).';
    }

    if (! in_array($values['env'], sso_envs(), true)) {
        $errors[] = 'Environment must be staging or production.';
    }

    if (! preg_match('/^[A-Za-z0-9_.-]{1,128}$/', $values['client_id'])) {
        $errors[] = 'client_id must be 1-128 chars of A-Z a-z 0-9 _ . -';
    }

    if ('' === $values['client_secret'] || strlen($values['client_secret']) > 255) {
        $errors[] = 'client_secret is required (max 255 chars).';
    }

    foreach (['redirect_uri' => true, 'api_base_url' => false, 'portal_sso_url' => false] as $key => $isRequired) {
        if ('' === $values[$key] && ! $isRequired) {
            $values[$key] = null;

            continue;
        }

        try {
            sso_assert_url($key, $values[$key]);
        } catch (\RuntimeException) {
            $errors[] = $key . ' must be an https URL (http only for loopback).';
        }
    }

    return ['values' => $values, 'errors' => $errors];
}

$adminPassword = \Env::get('SSO_ADMIN_PASSWORD');
if (null === $adminPassword || strlen($adminPassword) < SSO_ADMIN_MIN_PASSWORD_LENGTH) {
    admin_die(
        logDetail: 'SSO_ADMIN_PASSWORD missing or shorter than ' . SSO_ADMIN_MIN_PASSWORD_LENGTH . ' chars',
        page: 'Admin is not configured.',
        status: 503,
    );
}

try {
    $baseSessionName = sso_session_name();
} catch (\Throwable $e) {
    admin_die(logDetail: $e->getMessage(), page: 'Admin is not configured.', status: 503);
}

$host = strtolower((string) parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
$isLoopbackHost = in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);

sso_boot_session($baseSessionName . '_admin', ! $isLoopbackHost);

if (! isset($_SESSION['csrf']) || ! is_string($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (! in_array($requestMethod, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    admin_die(logDetail: 'method ' . $requestMethod, page: 'Method not allowed.', status: 405);
}

if ('POST' === $requestMethod) {
    $postedCsrf = $_POST['csrf'] ?? null;
    if (! is_string($postedCsrf) || ! hash_equals($_SESSION['csrf'], $postedCsrf)) {
        admin_die(logDetail: 'csrf mismatch', page: 'Invalid or expired form; reload the page.', status: 400);
    }

    $action = $_POST['action'] ?? null;
    $isAdmin = true === ($_SESSION['is_admin'] ?? false);

    if ('login' === $action) {
        $postedPassword = $_POST['password'] ?? null;
        if (is_string($postedPassword) && hash_equals($adminPassword, $postedPassword)) {
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
        } else {
            // Slow down password guessing.
            usleep(700000);
            $_SESSION['flash_errors'] = ['Wrong password.'];
        }
    } elseif ('logout' === $action) {
        unset($_SESSION['is_admin']);
        session_regenerate_id(true);
    } elseif (! $isAdmin) {
        $_SESSION['flash_errors'] = ['Login required.'];
    } elseif ('create' === $action) {
        $checked = admin_validate_client($_POST);
        $values = $checked['values'];

        if ([] !== $checked['errors']) {
            $_SESSION['flash_errors'] = $checked['errors'];
        } elseif (null !== sso_store()->findByEnv((string) $values['env'])) {
            $_SESSION['flash_errors'] = [
                'A ' . $values['env'] . ' client is already registered. Delete it before adding another.',
            ];
        } else {
            try {
                sso_store()->create(
                    label: (string) $values['label'],
                    env: (string) $values['env'],
                    clientId: (string) $values['client_id'],
                    clientSecret: (string) $values['client_secret'],
                    redirectUri: (string) $values['redirect_uri'],
                    apiBaseUrl: $values['api_base_url'],
                    portalSsoUrl: $values['portal_sso_url'],
                );
                $_SESSION['flash_ok'] = 'Client added.';
            } catch (\PDOException $e) {
                $_SESSION['flash_errors'] = ('23000' === $e->getCode())
                    ? ['client_id already exists; delete it first to replace.']
                    : ['Could not save the client; see server log.'];
                error_log('[partner-sso-admin] create: ' . $e->getMessage());
            }
        }
    } elseif ('delete' === $action) {
        $rowId = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (false === $rowId) {
            $_SESSION['flash_errors'] = ['Invalid client id.'];
        } else {
            sso_store()->delete($rowId);
            $_SESSION['flash_ok'] = 'Client deleted.';
        }
    }

    header('Location: admin.php', true, 303);
    exit;
}

$flashOk = $_SESSION['flash_ok'] ?? null;
$flashErrors = is_array($_SESSION['flash_errors'] ?? null) ? $_SESSION['flash_errors'] : [];
unset($_SESSION['flash_ok'], $_SESSION['flash_errors']);

$isAdmin = true === ($_SESSION['is_admin'] ?? false);
$csrf = admin_e($_SESSION['csrf']);
$rpBase = sso_rp_base();
$callbackDefault = null === $rpBase ? '' : $rpBase . '/callback.php';

try {
    $clients = $isAdmin ? sso_store()->all() : [];
} catch (\Throwable $e) {
    admin_die(logDetail: 'list: ' . $e->getMessage(), page: 'Could not read the client list.', status: 500);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SSO sample admin</title>
<style>
body { font: 14px/1.5 system-ui, sans-serif; margin: 2rem auto; max-width: 70rem; padding: 0 1rem; }
table { border-collapse: collapse; width: 100%; }
th, td { border: 1px solid #ccc; padding: .4rem .6rem; text-align: left; vertical-align: top; word-break: break-all; }
label { display: block; margin: .6rem 0 .2rem; font-weight: 600; }
input[type=text], input[type=password], select { width: 100%; max-width: 40rem; padding: .35rem; }
.ok { color: #060; } .err { color: #a00; } .hint { color: #666; font-weight: 400; }
</style>
</head>
<body>
<h1>SSO sample admin</h1>

<?php if (null !== $flashOk): ?>
<p class="ok"><?= admin_e($flashOk) ?></p>
<?php endif; ?>
<?php foreach ($flashErrors as $flashError): ?>
<p class="err"><?= admin_e($flashError) ?></p>
<?php endforeach; ?>

<?php if (! $isAdmin): ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="login">
    <label for="password">Password</label>
    <input type="password" id="password" name="password" autocomplete="current-password" required>
    <p><button type="submit">Log in</button></p>
</form>
<?php else: ?>
<form method="post">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="logout">
    <button type="submit">Log out</button>
</form>

<h2>Clients</h2>
<?php if ([] === $clients): ?>
<p>No clients yet.</p>
<?php else: ?>
<table>
<thead>
<tr><th>Label</th><th>env</th><th>client_id</th><th>redirect_uri</th><th>API base</th><th>Portal SSO</th><th>Added (UTC)</th><th>Start link</th><th></th></tr>
</thead>
<tbody>
<?php foreach ($clients as $client): ?>
<?php
    $rowEnv = strtolower(trim((string) ($client['env'] ?? '')));
    $rowEnvOk = in_array($rowEnv, sso_envs(), true);
    $startLink = $rowEnvOk
        ? sso_start_url((string) $client['redirect_uri'], $rowEnv)
        : '';
    $apiHint = $rowEnvOk ? sso_api_env_key($rowEnv) : '';
    $portalHint = $rowEnvOk ? sso_portal_env_key($rowEnv) : '';
?>
<tr>
    <td><?= admin_e($client['label']) ?></td>
    <td><?= $rowEnvOk ? admin_e($rowEnv) : '<span class="err">missing — delete and add again</span>' ?></td>
    <td><?= admin_e($client['client_id']) ?><br><span class="hint">secret stored</span></td>
    <td><?= admin_e($client['redirect_uri']) ?></td>
    <td><?= admin_e($client['api_base_url'] ?? ($rowEnvOk ? '(.env ' . $apiHint . ')' : '')) ?></td>
    <td><?= admin_e($client['portal_sso_url'] ?? ($rowEnvOk ? '(.env ' . $portalHint . ')' : '')) ?></td>
    <td><?= admin_e($client['created_at']) ?></td>
    <td><?php if ('' !== $startLink): ?><a href="<?= admin_e($startLink) ?>">start</a><?php endif; ?></td>
    <td>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= admin_e($client['id']) ?>">
            <button type="submit">Delete</button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>

<h2>Add client</h2>
<form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="create">

    <label for="label">Label</label>
    <input type="text" id="label" name="label" maxlength="100" required>

    <label for="env">Environment</label>
    <select id="env" name="env" required>
        <option value="staging">staging</option>
        <option value="production">production</option>
    </select>
    <p class="hint">Same word as <code>?env=</code> on the Sysref start URL. You choose it before Sysref creates a client id. One row per environment. Blank API and portal fields read <code>SYSREF_API_BASE_URL_STAGING</code> or <code>SYSREF_API_BASE_URL_PRODUCTION</code> (and the matching <code>CUSTOMER_PORTAL_SSO_URL_*</code> keys) from <code>.env</code>.</p>
    <?php if (null !== $rpBase): ?>
    <p class="hint">The Sysref start URL for this host is <code><?= admin_e($rpBase) ?>/start.php?env=staging</code> or <code><?= admin_e($rpBase) ?>/start.php?env=production</code>. Save that URL in Sysref before you add the row. It does not contain a client id.</p>
    <?php endif; ?>

    <label for="client_id">client_id</label>
    <input type="text" id="client_id" name="client_id" maxlength="128" required>

    <label for="client_secret">client_secret</label>
    <input type="password" id="client_secret" name="client_secret" maxlength="255" required>

    <label for="redirect_uri">redirect_uri <span class="hint">exact match of the URI registered in Sysref. This host is filled in.</span></label>
    <input type="text" id="redirect_uri" name="redirect_uri" value="<?= admin_e($callbackDefault) ?>" required>

    <label for="api_base_url">API base URL <span class="hint">optional, includes /api. Blank uses the .env key for the environment above.</span></label>
    <input type="text" id="api_base_url" name="api_base_url">

    <label for="portal_sso_url">Portal SSO URL <span class="hint">optional. Blank uses the .env key for the environment above (portal path <code>/sso/authorize</code>).</span></label>
    <input type="text" id="portal_sso_url" name="portal_sso_url">

    <p><button type="submit">Add client</button></p>
</form>
<?php endif; ?>
</body>
</html>
