<?php
// File: /modules/student/my_requests.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('student');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

// Filters
$statusFilter = $_GET['status'] ?? '';
$search       = trim($_GET['q'] ?? '');
$page         = (int)($_GET['page'] ?? 1);
$perPage      = 10;

$where = ["t.student_id = ?"];
$params = [$sid];

if ($statusFilter) { $where[] = "t.status = ?"; $params[] = $statusFilter; }
if ($search) { $where[] = "(t.title LIKE ? OR t.description LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

$whereSQL = implode(' AND ', $where);

$totalStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets t WHERE $whereSQL");
$totalStmt->execute($params);
$totalCount = $totalStmt->fetchColumn();
$pag = paginate($totalCount, $page, $perPage);

$stmt = $pdo->prepare("SELECT t.*, u.name as staff_name FROM tickets t
    LEFT JOIN ticket_assignments ta ON ta.ticket_id = t.id
    LEFT JOIN users u ON u.id = ta.staff_id
    WHERE $whereSQL ORDER BY t.created_at DESC LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute($params);
$tickets = $stmt->fetchAll();

// View single ticket
$viewTicket = null;
$ticketHistory = [];
$ticketFeedback = null;
if (isset($_GET['view'])) {
    $vs = $pdo->prepare("SELECT t.*, u.name as assigned_staff FROM tickets t
        LEFT JOIN ticket_assignments ta ON ta.ticket_id = t.id
        LEFT JOIN users u ON u.id = ta.staff_id
        WHERE t.id=? AND t.student_id=? LIMIT 1");
    $vs->execute([$_GET['view'], $sid]);
    $viewTicket = $vs->fetch();

    if ($viewTicket) {
        $hs = $pdo->prepare("SELECT th.*, u.name as actor FROM ticket_history th JOIN users u ON u.id=th.user_id WHERE th.ticket_id=? AND th.is_public=1 ORDER BY th.created_at ASC");
        $hs->execute([$viewTicket['id']]);
        $ticketHistory = $hs->fetchAll();

        $fb = $pdo->prepare("SELECT * FROM feedback WHERE ticket_id=? AND student_id=?");
        $fb->execute([$viewTicket['id'], $sid]);
        $ticketFeedback = $fb->fetch();
    }
}

$pageTitle = 'My Requests';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/student_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">My Maintenance Requests</div>
    </div>
    <main class="content">
        <?= showFlash() ?>

        <?php if ($viewTicket): ?>
        <!-- ===== SINGLE TICKET VIEW ===== -->
        <div class="page-header">
            <div class="page-header-left">
                <div class="breadcrumb">
                    <a href="<?= BASE_URL ?>/modules/student/my_requests.php">My Requests</a>
                    <span>›</span> Ticket #<?= $viewTicket['id'] ?>
                </div>
                <h1><?= e($viewTicket['title']) ?></h1>
            </div>
            <a href="<?= BASE_URL ?>/modules/student/my_requests.php" class="btn btn-secondary">← Back</a>
        </div>

        <div class="dashboard-grid">
            <div>
                <div class="card" style="margin-bottom:16px">
                    <div class="card-header">
                        <h3>Ticket Information</h3>
                        <?= statusBadge($viewTicket['status']) ?>
                    </div>
                    <div class="card-body">
                        <div class="ticket-meta">
                            <div class="ticket-meta-item"><label>Ticket ID</label><span>#<?= $viewTicket['id'] ?></span></div>
                            <div class="ticket-meta-item"><label>Category</label><span><?= ucfirst($viewTicket['category']) ?></span></div>
                            <div class="ticket-meta-item"><label>Priority</label><span><?= priorityBadge($viewTicket['priority']) ?></span></div>
                            <div class="ticket-meta-item"><label>Location</label><span><?= e($viewTicket['location'] ?: 'N/A') ?></span></div>
                            <div class="ticket-meta-item"><label>Submitted</label><span><?= formatDate($viewTicket['created_at']) ?></span></div>
                            <div class="ticket-meta-item"><label>Assigned To</label><span><?= e($viewTicket['assigned_staff'] ?? 'Not yet assigned') ?></span></div>
                        </div>
                        <p style="color:var(--text-muted);font-size:.875rem;line-height:1.7"><?= nl2br(e($viewTicket['description'])) ?></p>
                    </div>
                </div>

                <?php if (in_array($viewTicket['status'], ['resolved','closed']) && !$ticketFeedback): ?>
                <div class="card" style="margin-bottom:16px">
                    <div class="card-header"><h3>Rate This Service</h3></div>
                    <div class="card-body">
                        <form method="POST" action="<?= BASE_URL ?>/modules/student/feedback.php">
                            <input type="hidden" name="ticket_id" value="<?= $viewTicket['id'] ?>">
                            <div class="form-group">
                                <label class="form-label">Your Rating</label>
                                <div class="star-rating" style="margin-bottom:12px">
                                    <input type="hidden" name="rating" value="0">
                                    <?php for ($i=1;$i<=5;$i++): ?><span class="star" data-val="<?= $i ?>">★</span><?php endfor; ?>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Comment (optional)</label>
                                <textarea name="comment" class="form-control" rows="3" placeholder="Tell us about your experience..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Submit Feedback</button>
                        </form>
                    </div>
                </div>
                <?php elseif ($ticketFeedback): ?>
                <div class="card">
                    <div class="card-body">
                        <p style="font-weight:600;margin-bottom:8px">✅ Your Feedback Submitted</p>
                        <div style="color:#f59e0b"><?= str_repeat('★', $ticketFeedback['rating']) ?><?= str_repeat('☆', 5-$ticketFeedback['rating']) ?></div>
                        <?php if ($ticketFeedback['comment']): ?>
                        <p style="margin-top:8px;color:var(--text-muted);font-size:.875rem"><?= e($ticketFeedback['comment']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div>
                <div class="card">
                    <div class="card-header"><h3>Activity Timeline</h3></div>
                    <div class="card-body">
                        <?php if (empty($ticketHistory)): ?>
                            <p style="color:var(--text-muted);font-size:.875rem">No activity yet.</p>
                        <?php else: ?>
                        <div class="timeline">
                            <?php foreach ($ticketHistory as $h): ?>
                            <div class="timeline-item">
                                <div class="timeline-dot">📝</div>
                                <div class="timeline-content">
                                    <strong><?= e($h['actor']) ?></strong>
                                    <?php if ($h['new_status']): ?>
                                        → <?= statusBadge($h['new_status']) ?>
                                    <?php endif; ?>
                                    <?php if ($h['note']): ?>
                                    <p><?= e($h['note']) ?></p>
                                    <?php endif; ?>
                                    <div class="timeline-time"><?= formatDate($h['created_at']) ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- ===== TICKET LIST ===== -->
        <div class="page-header">
            <div class="page-header-left">
                <h1>My Requests</h1>
                <p>Track all your maintenance requests</p>
            </div>
            <a href="<?= BASE_URL ?>/modules/student/submit_request.php" class="btn btn-primary">➕ New Request</a>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>All Requests (<?= $totalCount ?>)</h3>
            </div>
            <div class="card-body" style="padding-bottom:0">
                <form method="GET" class="table-controls" style="display:flex;flex-direction:row;">
                    <div class="search-box">
                        <span>🔍</span>
                        <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search requests..." data-search-table="ticketsTable">
                    </div>
                    <select name="status" class="filter-select" data-auto-submit>
                        <option value="">All Statuses</option>
                        <?php foreach (['open','assigned','in_progress','on_hold','resolved','closed','cancelled'] as $s): ?>
                        <option value="<?= $s ?>" <?= $statusFilter===$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="table-wrapper">
            <?php if (empty($tickets)): ?>
                <div class="empty-state">
                    <div class="empty-icon">🔧</div>
                    <h3>No requests found</h3>
                    <p><?= $search || $statusFilter ? 'Try changing your filters.' : 'Submit your first maintenance request.' ?></p>
                </div>
            <?php else: ?>
            <table class="table" id="ticketsTable">
                <thead>
                    <tr>
                        <th data-sort>ID</th>
                        <th data-sort>Title</th>
                        <th data-sort>Category</th>
                        <th data-sort>Priority</th>
                        <th data-sort>Status</th>
                        <th data-sort>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $t): ?>
                    <tr>
                        <td><strong>#<?= $t['id'] ?></strong></td>
                        <td><?= e($t['title']) ?></td>
                        <td><span class="chip"><?= ucfirst($t['category']) ?></span></td>
                        <td><?= priorityBadge($t['priority']) ?></td>
                        <td><?= statusBadge($t['status']) ?></td>
                        <td><?= formatDate($t['created_at'], 'd M Y') ?></td>
                        <td>
                            <a href="?view=<?= $t['id'] ?>" class="btn btn-sm btn-outline">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?>
            <div class="card-footer">
                <?= paginationLinks($pag, '?status='.urlencode($statusFilter).'&q='.urlencode($search)) ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
