<?php
declare(strict_types=1);

/**
 * Live Terminal page (User and Agent accounts; the Admin sees the same
 * terminal on the Admin dashboard).
 *
 * The latest 10 SMS received into user accounts across the whole panel,
 * updating in real time. Number and OTP show with the last two digits
 * masked (**); platform, country and CLI Range are shown. When no SMS
 * has been received yet, the terminal stays empty.
 */
$isAgent = (($_SESSION['auth_role'] ?? '') === 'agent');
if ($isAgent) {
    require_once __DIR__ . '/../agent/layout.php';
    renderAgentHeader('Live Terminal', 'terminal');
} else {
    require_once __DIR__ . '/layout.php';
    renderUserHeader('Live Terminal', 'terminal');
}
?>
<?php require __DIR__ . '/../partials/live_terminal.php'; ?>
<p style="color:var(--muted);font-size:13px;text-align:center;">
  Latest 10 SMS received across the panel, live. Number and OTP last two digits are hidden for safety.
</p>
<?php $isAgent ? renderAgentFooter() : renderUserFooter(); ?>
