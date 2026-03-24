<?php
// File: /modules/student/feedback.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('student');
$user = currentUser();
$pdo  = getDBConnection();
$sid  = $user['id'];

// Handle feedback submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $rating   = (int)($_POST['rating'] ?? 0);
    $comment  = trim($_POST['comment'] ?? '');

    if ($ticketId && $rating >= 1 && $rating <= 5) {
        // Verify ticket belongs to student and is resolved
        $check = $pdo->prepare("SELECT id FROM tickets WHERE id=? AND student_id=? AND status IN ('resolved','closed')");
        $check->execute([$ticketId, $sid]);
        if ($check->fetch()) {
            // Upsert feedback
            $fb = $pdo->prepare("INSERT INTO feedback (ticket_id, student_id, rating, comment) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment)");
            $fb->execute([$ticketId, $sid, $rating, $comment]);
            logAction('Submit feedback', 'student', "Ticket #$ticketId rated $rating stars");
            setFlash('success', 'Thank you for your feedback!');
        }
    }
    redirect(BASE_URL . '/modules/student/feedback.php');
}

// Tickets awaiting feedback
$pending = $pdo->prepare("SELECT t.* FROM tickets t
    LEFT JOIN feedback f ON f.ticket_id = t.id
    WHERE t.student_id=? AND t.status IN ('resolved','closed') AND f.id IS NULL
    ORDER BY t.updated_at DESC");
$pending->execute([$sid]);
$pendingFeedback = $pending->fetchAll();

// Submitted feedbacks
$submitted = $pdo->prepare("SELECT f.*, t.title, t.category FROM feedback f
    JOIN tickets t ON t.id = f.ticket_id
    WHERE f.student_id=? ORDER BY f.created_at DESC");
$submitted->execute([$sid]);
$submittedFeedback = $submitted->fetchAll();

$pageTitle = 'Feedback';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/student_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar">
        <button class="topbar-menu-btn">☰</button>
        <div class="topbar-title">Feedback</div>
    </div>
    <main class="content">
        <?= showFlash() ?>
        <div class="page-header">
            <div class="page-header-left">
                <h1>Feedback</h1>
                <p>Rate your maintenance experience to help us improve</p>
            </div>
        </div>

        <?php if (!empty($pendingFeedback)): ?>
        <div class="card" style="margin-bottom:20px">
            <div class="card-header"><h3>⏳ Awaiting Your Feedback (<?= count($pendingFeedback) ?>)</h3></div>
            <div class="card-body">
            <?php foreach ($pendingFeedback as $t): ?>
            <div style="border:1px solid var(--border);border-radius:var(--radius-sm);padding:16px;margin-bottom:12px">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:12px">
                    <div>
                        <strong>#<?= $t['id'] ?> – <?= e($t['title']) ?></strong>
                        <div style="font-size:.8rem;color:var(--text-muted)"><?= ucfirst($t['category']) ?> · Resolved <?= formatDate($t['updated_at'], 'd M Y') ?></div>
                    </div>
                    <?= statusBadge($t['status']) ?>
                </div>
                <form method="POST" style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
                    <input type="hidden" name="ticket_id" value="<?= $t['id'] ?>">
                    <div>
                        <label class="form-label" style="font-size:.8rem">Rating</label>
                        <div class="star-rating">
                            <input type="hidden" name="rating" value="0">
                            <?php for ($i=1;$i<=5;$i++): ?><span class="star">★</span><?php endfor; ?>
                        </div>
                    </div>
                    <div style="flex:1;min-width:200px">
                        <label class="form-label" style="font-size:.8rem">Comment (optional)</label>
                        <input type="text" name="comment" class="form-control" placeholder="Your experience...">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Submit ⭐</button>
                </form>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Submitted Feedback History -->
        <div class="card">
            <div class="card-header"><h3>My Feedback History</h3></div>
            <?php if (empty($submittedFeedback)): ?>
            <div class="empty-state"><div class="empty-icon">⭐</div><h3>No feedback yet</h3><p>Your submitted feedback will appear here.</p></div>
            <?php else: ?>
            <div class="table-wrapper">
            <table class="table">
                <thead><tr><th>Ticket</th><th>Category</th><th>Rating</th><th>Comment</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($submittedFeedback as $f): ?>
                <tr>
                    <td><?= e($f['title']) ?></td>
                    <td><span class="chip"><?= ucfirst($f['category']) ?></span></td>
                    <td style="color:#f59e0b"><?= str_repeat('★',$f['rating']) ?><?= str_repeat('☆',5-$f['rating']) ?></td>
                    <td><?= e($f['comment'] ?: '—') ?></td>
                    <td><?= formatDate($f['created_at'], 'd M Y') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
