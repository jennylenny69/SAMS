<?php
// File: /includes/functions.php
// Shared utility functions

/**
 * Sanitize output for HTML display
 */
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

/**
 * Format a MySQL datetime to human-readable
 */
function formatDate(string $date, string $format = 'd M Y, H:i'): string {
    return date($format, strtotime($date));
}

/**
 * Return a Bootstrap badge class based on ticket status
 */
function statusBadge(string $status): string {
    $map = [
        'open'                => 'badge-open',
        'assigned'            => 'badge-assigned',
        'in_progress'         => 'badge-progress',
        'on_hold'             => 'badge-hold',
        'partially_resolved'  => 'badge-partial',
        'resolved'            => 'badge-resolved',
        'closed'              => 'badge-closed',
        'cancelled'           => 'badge-cancelled',
    ];
    $label = ucfirst(str_replace('_', ' ', $status));
    $cls   = $map[$status] ?? 'badge-secondary';
    return "<span class=\"badge $cls\">$label</span>";
}

/**
 * Return a badge for priority
 */
function priorityBadge(string $priority): string {
    $map = [
        'low'       => 'priority-low',
        'medium'    => 'priority-medium',
        'high'      => 'priority-high',
        'emergency' => 'priority-emergency',
    ];
    $label = ucfirst($priority);
    $cls   = $map[$priority] ?? 'priority-medium';
    return "<span class=\"priority-badge $cls\">$label</span>";
}

/**
 * Flash message system
 */
function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function showFlash(): string {
    $flash = getFlash();
    if (!$flash) return '';
    $icon = $flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '✗' : 'ℹ');
    return "<div class=\"alert alert-{$flash['type']}\">$icon " . e($flash['message']) . "</div>";
}

/**
 * Redirect helper
 */
function redirect(string $url): void {
    header("Location: $url");
    exit;
}

/**
 * Paginate a query
 */
function paginate(int $total, int $page, int $perPage = 15): array {
    $totalPages = (int) ceil($total / $perPage);
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;
    return ['total' => $total, 'page' => $page, 'per_page' => $perPage,
            'total_pages' => $totalPages, 'offset' => $offset];
}

/**
 * Render pagination links
 */
function paginationLinks(array $p, string $url): string {
    if ($p['total_pages'] <= 1) return '';
    $html = '<div class="pagination">';
    if ($p['page'] > 1)
        $html .= "<a href=\"{$url}&page=" . ($p['page'] - 1) . "\" class=\"page-btn\">‹ Prev</a>";
    for ($i = 1; $i <= $p['total_pages']; $i++) {
        $active = $i === $p['page'] ? ' active' : '';
        $html .= "<a href=\"{$url}&page=$i\" class=\"page-btn$active\">$i</a>";
    }
    if ($p['page'] < $p['total_pages'])
        $html .= "<a href=\"{$url}&page=" . ($p['page'] + 1) . "\" class=\"page-btn\">Next ›</a>";
    $html .= '</div>';
    return $html;
}

/**
 * Compute SLA status
 */
function getSlaStatus(string $deadline): string {
    $now = time();
    $dl  = strtotime($deadline);
    $diff = $dl - $now;
    if ($diff < 0)   return 'breached';
    if ($diff < 3600) return 'at_risk';
    return 'on_track';
}

/**
 * Handle file upload
 */
function uploadFile(array $file, string $subfolder = ''): string|false {
    $allowed = ['jpg','jpeg','png','gif','webp'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) return false;
    if ($file['size'] > 5 * 1024 * 1024) return false; // 5MB max

    $dir = UPLOAD_PATH . ($subfolder ? $subfolder . '/' : '');
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $filename = uniqid() . '_' . time() . '.' . $ext;
    if (move_uploaded_file($file['tmp_name'], $dir . $filename)) {
        return ($subfolder ? $subfolder . '/' : '') . $filename;
    }
    return false;
}
