<?php
$user = require_user();
$isAdmin = $user['role'] === 'admin';
$canEdit = $isAdmin || $user['role'] === 'teacher';
$title = '志願排課';

function valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
}

function valid_time(string $value): bool
{
    return preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $value) === 1;
}

function time_minutes(string $time): int
{
    [$hour, $minute] = array_map('intval', explode(':', $time));
    return $hour * 60 + $minute;
}

$requestedWeek = (string) ($_GET['week'] ?? '');
$week = new DateTimeImmutable(valid_date($requestedWeek) ? $requestedWeek : 'today');
$week = $week->modify('monday this week');
$monday = $week->format('Y-m-d');
$weekUrl = '/?page=schedule&week=' . $monday;
$edit = null;
$error = '';
if ($isPost) {
    require_user(['teacher', 'admin']);
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $existing = null;
    if (in_array($action, ['move', 'delete', 'update'], true)) {
        if ($action === 'move') { require_user(['admin']); }
        $existing = query('SELECT * FROM courses WHERE id = ?', [$id])->fetch();
        if (!$existing) { abort_request(404, '找不到課程。'); }
        if (!$isAdmin && (int) $existing['user_id'] !== (int) $user['id']) {
            abort_request(403, '只能變更自己的課程。');
        }
    }
    if ($action === 'delete') {
        query('DELETE FROM courses WHERE id = ? AND (? = 1 OR user_id = ?)', [$id, (int) $isAdmin, $user['id']]);
        go($weekUrl);
    }
    if (!in_array($action, ['move', 'update', 'create'], true)) {
        abort_request(422, '無效的操作。');
    }

    $date = (string) ($_POST['booking_date'] ?? '');
    $start = (string) ($_POST['start_time'] ?? '');
    $end = (string) ($_POST['end_time'] ?? '');
    if ($action === 'move') {
        if (!valid_date($date) || !valid_time($start)) { abort_request(422, '日期或開始時間無效。'); }
        $duration = strtotime($existing['end_time']) - strtotime($existing['start_time']);
        $newStart = new DateTimeImmutable("$date $start");
        $newEnd = $newStart->modify('+' . $duration . ' seconds');
        if ($newEnd->format('Y-m-d') !== $date) { abort_request(422, '調整後會跨日，請選更早的時段。'); }
        query('UPDATE courses SET booking_date = ?, start_time = ?, end_time = ? WHERE id = ?',
            [$date, $start, $newEnd->format('H:i'), $id]);
        go($weekUrl . '&saved=1');
    }

    $teacherId = $isAdmin ? (int) ($_POST['user_id'] ?? 0) : $user['id'];
    $roomId = (int) ($_POST['classroom_id'] ?? 0);
    $courseTitle = trim((string) ($_POST['title'] ?? ''));
    $form = ['title' => $courseTitle, 'user_id' => $teacherId, 'classroom_id' => $roomId,
        'booking_date' => $date, 'start_time' => $start, 'end_time' => $end];
    if (!valid_date($date) || !valid_time($start) || !valid_time($end) || $start >= $end
        || $courseTitle === '' || mb_strlen($courseTitle) > 100) {
        $error = '請輸入課程名稱、有效日期，以及當天起訖時間。';
    } elseif (!query("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND status = 'approved'", [$teacherId])->fetch()
        || !query('SELECT id FROM classrooms WHERE id = ?', [$roomId])->fetch()) {
        $error = '請選擇已通過審核的老師和現有教室。';
    } elseif ($action === 'update') {
        query('UPDATE courses SET title = ?, user_id = ?, classroom_id = ?, booking_date = ?, start_time = ?, end_time = ?
            WHERE id = ? AND (? = 1 OR user_id = ?)', [...array_values($form), $id, (int) $isAdmin, $user['id']]);
        go('/?page=schedule&week=' . $date . '&saved=1');
    } else {
        query('INSERT INTO courses (title, user_id, classroom_id, booking_date, start_time, end_time)
            VALUES (?, ?, ?, ?, ?, ?)', array_values($form));
        go('/?page=schedule&week=' . $date . '&saved=1');
    }
    if ($action === 'update') { $edit = ['id' => $id] + $form; }
} elseif ($canEdit && isset($_GET['edit'])) {
    $edit = query('SELECT * FROM courses WHERE id = ? AND (? = 1 OR user_id = ?)',
        [(int) $_GET['edit'], (int) $isAdmin, $user['id']])->fetch();
    if (!$edit) { abort_request(404, '找不到可編輯的課程。'); }
}

$form ??= $edit ?: ['title' => '', 'user_id' => '', 'classroom_id' => '', 'booking_date' => ($monday === date('Y-m-d', strtotime('monday this week')) ? date('Y-m-d') : $monday),
    'start_time' => '09:00', 'end_time' => '10:00'];
$rooms = $canEdit ? query('SELECT id, code, name FROM classrooms ORDER BY code')->fetchAll() : [];
$teachers = $isAdmin ? query("SELECT id, name, email FROM users WHERE role = 'teacher' AND status = 'approved' ORDER BY id")->fetchAll() : [];
$courseQuery = 'SELECT c.*, u.name AS teacher, r.code AS room
    FROM courses c JOIN users u ON c.user_id = u.id JOIN classrooms r ON c.classroom_id = r.id';
$order = ' ORDER BY c.booking_date, c.start_time, c.id';
$weekly = query($courseQuery . ' WHERE c.booking_date >= ? AND c.booking_date < ?' . $order,
    [$monday, $week->modify('+7 days')->format('Y-m-d')])->fetchAll();
$byDay = [];
foreach ($weekly as $course) { $byDay[$course['booking_date']][] = $course; }
$ownCourses = $isAdmin ? query($courseQuery . $order)->fetchAll()
    : ($canEdit ? query($courseQuery . ' WHERE c.user_id = ?' . $order, [$user['id']])->fetchAll() : []);
$conflicts = $isAdmin ? query('SELECT a.title AS first_course, b.title AS second_course, a.booking_date,
    MAX(a.start_time, b.start_time) AS overlap_start, MIN(a.end_time, b.end_time) AS overlap_end,
    r.code AS room, u.name AS teacher, a.classroom_id = b.classroom_id AS same_room,
    a.user_id = b.user_id AS same_teacher
    FROM courses a JOIN courses b ON a.id < b.id AND a.booking_date = b.booking_date
      AND a.start_time < b.end_time AND b.start_time < a.end_time
      AND (a.classroom_id = b.classroom_id OR a.user_id = b.user_id)
    JOIN classrooms r ON r.id = a.classroom_id JOIN users u ON u.id = a.user_id
    ORDER BY a.booking_date, overlap_start, a.id, b.id')->fetchAll() : [];
?>
<h1>志願排課</h1>
<?php if (isset($_GET['saved'])): ?><p class="notice" role="status">課程已儲存。</p><?php endif ?>
<?php if ($canEdit): ?>
<section class="panel">
    <h2><?= $edit ? '修改課程' : '登記課程' ?></h2>
    <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="<?= e($weekUrl) ?>" class="fields schedule-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= e($edit['id']) ?>"><?php endif ?>
        <label>課程<input name="title" maxlength="100" required value="<?= e($form['title']) ?>"></label>
        <?php if ($isAdmin): ?><label>老師<select name="user_id" required><option value="">選擇老師</option>
            <?php foreach ($teachers as $teacher): ?>
            <option value="<?= e($teacher['id']) ?>" <?= $form['user_id'] == $teacher['id'] ? 'selected' : '' ?>>
                <?= e($teacher['name']) ?>（<?= e($teacher['email']) ?>）</option>
            <?php endforeach ?>
        </select></label><?php endif ?>
        <label>希望的教室<select name="classroom_id" required><option value="">選擇教室</option>
            <?php foreach ($rooms as $room): ?>
            <option value="<?= e($room['id']) ?>" <?= $form['classroom_id'] == $room['id'] ? 'selected' : '' ?>><?= e($room['code'] . ' ' . $room['name']) ?></option>
            <?php endforeach ?>
        </select></label>
        <label>日期<input name="booking_date" type="date" required value="<?= e($form['booking_date']) ?>"></label>
        <label>開始<input name="start_time" type="time" required value="<?= e($form['start_time']) ?>"></label>
        <label>結束<input name="end_time" type="time" required value="<?= e($form['end_time']) ?>"></label>
        <div class="actions"><button>儲存課程</button><?php if ($edit): ?><a href="<?= e($weekUrl) ?>">取消</a><?php endif ?></div>
    </form>
</section>
<?php endif ?>
<section class="panel">
    <h2>每週排課</h2>
    <p class="actions">
        <a href="/?page=schedule&amp;week=<?= e($week->modify('-7 days')->format('Y-m-d')) ?>">← 上週</a>
        <strong><?= e($week->format('Y/m/d')) ?> – <?= e($week->modify('+6 days')->format('m/d')) ?></strong>
        <a href="/?page=schedule&amp;week=<?= e($week->modify('+7 days')->format('Y-m-d')) ?>">下週 →</a>
        <a href="/?page=schedule">本週</a>
    </p>
    <?php if (!$weekly): ?>
        <p class="notice">這一週沒有課程。<?= $canEdit ? '登記一堂課後，課程會出現在對應的日期及時間。' : '可切換其他週查看排課。' ?></p>
    <?php endif ?>
    <p class="calendar-hint">
        <?php if ($isAdmin): ?>抓住課程卡，直接拖到想安排的日期與開始時間。每 15 分鐘一格，課程長度會保留。
        <?php elseif ($canEdit): ?>週曆顯示全體課程。自己的課程可在下方「我的課程」修改，週曆拖移由管理員操作。
        <?php else: ?>目前以借用者身分瀏覽週曆。老師可以登記課程，管理員可以拖移排課。<?php endif ?>
    </p>
    <?php if ($isAdmin && $weekly): ?>
        <form id="move-course" method="post" action="<?= e($weekUrl) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="move">
            <input type="hidden" name="id">
            <input type="hidden" name="booking_date">
            <input type="hidden" name="start_time">
        </form>
    <?php endif ?>
    <p id="move-status" class="move-status" role="status"></p>
    <div class="calendar-scroll" tabindex="0" aria-label="排課週曆">
        <div class="week">
            <div class="week-head">時間</div>
            <?php foreach (['一', '二', '三', '四', '五', '六', '日'] as $offset => $weekday):
                $day = $week->modify("+$offset days")->format('Y-m-d'); ?>
                <div class="week-head<?= $day === date('Y-m-d') ? ' today' : '' ?>">
                    <?= e(substr($day, 5)) ?>（<?= e($weekday) ?>）
                </div>
            <?php endforeach ?>
            <div class="time-axis">
                <?php for ($hour = 0; $hour < 24; $hour++): ?>
                    <div><?= e(sprintf('%02d:00', $hour)) ?></div>
                <?php endfor ?>
            </div>
            <?php for ($offset = 0; $offset < 7; $offset++):
                $day = $week->modify("+$offset days")->format('Y-m-d');
                $laneEnds = [];
                $positioned = [];
                foreach ($byDay[$day] ?? [] as $course) {
                    $start = time_minutes($course['start_time']);
                    $lane = 0;
                    while (($laneEnds[$lane] ?? 0) > $start) { $lane++; }
                    $laneEnds[$lane] = time_minutes($course['end_time']);
                    $positioned[] = [$course, $start, $laneEnds[$lane] - $start, $lane];
                }
                $laneCount = max(1, count($laneEnds)); ?>
                <div class="calendar-day" data-date="<?= e($day) ?>">
                    <?php foreach ($positioned as [$course, $start, $length, $lane]): ?>
                        <article class="course" style="--start: <?= e($start) ?>; --length: <?= e($length) ?>; --lane: <?= e($lane) ?>; --lanes: <?= e($laneCount) ?>"
                            title="<?= e($course['title'] . ' · ' . $course['start_time'] . '–' . $course['end_time'] . ' · ' . $course['room'] . ' · ' . $course['teacher']) ?>"
                            <?= $isAdmin ? 'draggable="true" data-id="' . e($course['id']) . '" data-length="' . e($length) . '"' : '' ?>>
                            <small><?= e($course['start_time'] . '–' . $course['end_time']) ?></small>
                            <strong><?= e($course['title']) ?></strong>
                            <small><?= e($course['room'] . ' · ' . $course['teacher']) ?></small>
                        </article>
                    <?php endforeach ?>
                </div>
            <?php endfor ?>
        </div>
    </div>
</section>
<script src="/schedule.js?v=<?= e(filemtime(__DIR__ . '/../../public/schedule.js')) ?>" defer></script>
<?php if ($isAdmin): ?>
<section class="panel table-wrap" id="schedule-conflicts">
    <h2>全體課程時間衝突</h2>
    <?php if (!$conflicts): ?><p>目前沒有教室或老師的時段重疊。</p><?php else: ?>
    <table><thead><tr><th>重疊時段</th><th>課程</th><th>原因</th></tr></thead><tbody>
    <?php foreach ($conflicts as $conflict): ?><tr>
        <td><?= e($conflict['booking_date'] . ' ' . $conflict['overlap_start'] . '–' . $conflict['overlap_end']) ?></td>
        <td><?= e($conflict['first_course'] . '、' . $conflict['second_course']) ?></td>
        <td class="conflict">
            <?= $conflict['same_room'] ? e('同教室 ' . $conflict['room']) : '' ?>
            <?= $conflict['same_teacher'] ? e('同老師 ' . $conflict['teacher']) : '' ?>
        </td>
    </tr><?php endforeach ?>
    </tbody></table><?php endif ?>
</section>
<?php endif ?>
<?php if ($canEdit): ?>
<section class="panel table-wrap" id="schedule-courses">
<h2><?= $isAdmin ? '全體課程' : '我的課程' ?></h2>
<table><thead><tr><th>課程</th><th>日期與時間</th><th>教室</th><th>老師</th><th>操作</th></tr></thead><tbody>
<?php foreach ($ownCourses as $course): ?><tr>
    <td><?= e($course['title']) ?></td><td><?= e($course['booking_date'] . ' ' . $course['start_time'] . '–' . $course['end_time']) ?></td>
    <td><?= e($course['room']) ?></td><td><?= e($course['teacher']) ?></td>
    <td><form class="actions" method="post" action="<?= e($weekUrl) ?>" onsubmit="return confirm('確定刪除這門課程？')">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= e($course['id']) ?>">
        <a href="<?= e($weekUrl . '&edit=' . $course['id']) ?>">修改</a>
        <button class="secondary" name="action" value="delete">刪除</button>
    </form></td>
</tr><?php endforeach ?>
<?php if (!$ownCourses): ?><tr><td colspan="5">目前沒有課程。</td></tr><?php endif ?>
</tbody></table>
</section>
<?php endif ?>
