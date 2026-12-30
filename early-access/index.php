<?php

declare(strict_types=1);

const NOTIFY_ADDRESS = 'hello@vtptech.dev';
const DATABASE_FOLDER = 'early-access-data';
const MAX_EMAIL_LENGTH = 254;

function is_form_submission(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

// The form hides the "website" field from people, so only bots fill it in.
function is_bot(): bool
{
    return ($_POST['website'] ?? '') !== '';
}

function submitted_email(): ?string
{
    $value = $_POST['email'] ?? '';
    if (!is_string($value) || strlen($value) > MAX_EMAIL_LENGTH) {
        return null;
    }

    $email = filter_var(trim($value), FILTER_VALIDATE_EMAIL);
    return $email === false ? null : strtolower($email);
}

// Sits beside public_html, so nobody can open it in a browser.
function database_path(): string
{
    return dirname(__DIR__, 2) . '/' . DATABASE_FOLDER . '/signups.sqlite';
}

function open_database(): PDO
{
    $database = new PDO('sqlite:' . database_path());
    $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $database->exec(
        'CREATE TABLE IF NOT EXISTS signups (
            email TEXT PRIMARY KEY,
            requested_at TEXT NOT NULL
        )'
    );
    return $database;
}

// Returns false when the email is already on the list.
function save_signup(PDO $database, string $email): bool
{
    $statement = $database->prepare(
        'INSERT OR IGNORE INTO signups (email, requested_at) VALUES (?, ?)'
    );
    $statement->execute([$email, gmdate('Y-m-d\TH:i:s\Z')]);
    return $statement->rowCount() === 1;
}

function send_notification(string $subject, string $email): bool
{
    $headers = ['From' => NOTIFY_ADDRESS, 'Reply-To' => $email];
    return mail(NOTIFY_ADDRESS, $subject, $email, $headers, '-f' . NOTIFY_ADDRESS);
}

// If saving fails, the notification email still keeps the address.
function record_signup(string $email): bool
{
    try {
        $is_new = save_signup(open_database(), $email);
    } catch (PDOException $error) {
        error_log('Early access signup was not saved: ' . $error->getMessage());
        return send_notification('Platform early access (not saved to the list)', $email);
    }

    if ($is_new) {
        send_notification('Platform early access', $email);
    }
    return true;
}

function redirect_to(string $section): never
{
    header('Location: /#' . $section, true, 303);
    exit;
}

function handle_request(): never
{
    if (!is_form_submission()) {
        redirect_to('platform');
    }
    if (is_bot()) {
        redirect_to('early-access-thanks');
    }

    $email = submitted_email();
    if ($email !== null && record_signup($email)) {
        redirect_to('early-access-thanks');
    }
    redirect_to('early-access-error');
}

handle_request();
