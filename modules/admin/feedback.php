<?php
// File: /modules/admin/feedback.php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

requireRole('admin');
$pdo = getDBConnection();

$avgRating  = round($pdo->query("SELECT AVG(rating) FROM feedback")->fetchColumn(), 2);
$totalFeedback = $pdo->query("SELECT COUNT(*) FROM feedback")->fetchColumn();
$dist = $pdo->query("SELECT rating, COUNT(*) as cnt FROM feedback GROUP BY rating ORDER BY rating DESC")->fetchAll();

$page = (int)($_GET['page'] ?? 1);
$perPage = 15;
$total = $totalFeedback;
$pag = paginate($total, $page, $perPage);

$stmt = $pdo->prepare("SELECT f.*, t.title as ticket_title, t.category, s.name as student_name, st.name as staff_name
    FROM feedback f
    JOIN tickets t ON t.id=f.ticket_id
    JOIN users s ON s.id=f.student_id
    LEFT JOIN ticket_assignments ta ON ta.ticket_id=t.id
    LEFT JOIN users st ON st.id=ta.staff_id
    ORDER BY f.created_at DESC LIMIT {$pag['per_page']} OFFSET {$pag['offset']}");
$stmt->execute();
$feedbacks = $stmt->fetchAll();

$pageTitle = 'Feedback Review';
include __DIR__ . '/../../includes/header.php';
?>
<div class="app-wrapper">
<?php include __DIR__ . '/../../layouts/admin_sidebar.php'; ?>
<div class="main-content">
    <div class="topbar"><button class="topbar-menu-btn">☰</button><div class="topbar-title">Feedback Review</div></div>
    <main class="content">
        <div class="page-header">
            <div class="page-header-left"><h1>Feedback Review</h1><p>Student satisfaction ratings</p></div>
        </div>

        <!-- Summary -->
        <div style="display:grid;grid-template-columns:auto 1fr;gap:20px;margin-bottom:20px">
            <div class="card" style="min-width:200px;text-align:center;padding:24px">
                <div style="font-size:3rem;font-weight:700;color:var(--primary)"><?= $avgRating ?: '—' ?></div>
                <div style="color:#f59e0b;font-size:1.5rem;margin:4px 0">
                    <?php for($i=1;$i<=5;$i++) echo $avgRating>=$i?'★':'☆'; ?>
                </div>
                <div style="color:var(--text-muted);font-size:.82rem"><?= $totalFeedback ?> total ratings</div>
            </div>
            <div class="card">
                <div class="card-body">
                    <?php foreach ([5,4,3,2,1] as $r): ?>
                    <?php $cnt = 0; foreach($dist as $d) if($d['rating']==$r) $cnt=$d['cnt']; ?>
                    <?php $pct = $totalFeedback > 0 ? round($cnt/$totalFeedback*100) : 0; ?>
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
                        <span style="color:#f59e0b;min-width:70px"><?= str_repeat('★',$r) ?></span>
                        <div class="progress" style="flex:1"><div class="progress-bar <?= $r>=4?'green':($r==3?'orange':'red') ?>" style="width:<?= $pct ?>%"></div></div>
                        <span style="min-width:50px;font-size:.82rem;color:var(--text-muted)"><?= $cnt ?> (<?= $pct ?>%)</span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>All Feedback (<?= $totalFeedback ?>)</h3></div>
            <div class="table-wrapper">
            <?php if (empty($feedbacks)): ?>
            <div class="empty-state"><div class="empty-icon">⭐</div><h3>No feedback yet</h3></div>
            <?php else: ?>
            <table class="table">
                <thead><tr><th>Ticket</th><th>Category</th><th>Student</th><th>Staff</th><th>Rating</th><th>Comment</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($feedbacks as $f): ?>
                <tr>
                    <td><?= e($f['ticket_title']) ?></td>
                    <td><span class="chip"><?= ucfirst($f['category']) ?></span></td>
                    <td><?= e($f['student_name']) ?></td>
                    <td><?= e($f['staff_name'] ?? '—') ?></td>
                    <td style="color:#f59e0b;white-space:nowrap">
                        <?= str_repeat('★',$f['rating']) ?><?= str_repeat('☆',5-$f['rating']) ?>
                        <span style="color:var(--text-muted);font-size:.8rem;margin-left:4px">(<?= $f['rating'] ?>)</span>
                    </td>
                    <td style="max-width:200px;font-size:.82rem;color:var(--text-muted)"><?= e($f['comment'] ?: '—') ?></td>
                    <td style="font-size:.78rem;color:var(--text-muted)"><?= formatDate($f['created_at'],'d M Y') ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
            </div>
            <?php if ($pag['total_pages'] > 1): ?><div class="card-footer"><?= paginationLinks($pag,'?') ?></div><?php endif; ?>
        </div>
    </main>
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</div>
</div>
<script src="<?= BASE_URL ?>/assets/js/script.js"></script>
