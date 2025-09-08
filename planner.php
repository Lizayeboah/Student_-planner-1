<?php
// student-planner.php — Simple Student Planner (Subject, Task, Date)
// Storage: JSON file (data.json) in the same directory.
// Drop this file on any PHP server and visit it. No database required.

// --------- Config ---------
const DATA_FILE = __DIR__ . '/data.json';

// Ensure data file exists
if (!file_exists(DATA_FILE)) {
    file_put_contents(DATA_FILE, json_encode([]), LOCK_EX);
}

// Helpers
function load_tasks(): array {
    $raw = @file_get_contents(DATA_FILE);
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function save_tasks(array $tasks): void {
    // Re-index array and write atomically
    $json = json_encode(array_values($tasks), JSON_PRETTY_PRINT);
    $tmp  = DATA_FILE . '.tmp';
    file_put_contents($tmp, $json, LOCK_EX);
    rename($tmp, DATA_FILE);
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

// CSRF-lite token (optional but helpful)
session_start();
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['token'];

$tasks = load_tasks();
$errors = [];
$info   = '';

// Handle POST (add)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    if (!hash_equals($token, $_POST['token'] ?? '')) {
        $errors[] = 'Invalid session token. Please refresh the page and try again.';
    } else {
        $subject = trim($_POST['subject'] ?? '');
        $task    = trim($_POST['task'] ?? '');
        $date    = trim($_POST['date'] ?? '');

        if ($subject === '') $errors[] = 'Subject is required.';
        if ($task === '')    $errors[] = 'Task is required.';
        if ($date === '')    $errors[] = 'Date is required.';

        // Basic date validation (YYYY-MM-DD)
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = 'Please provide a valid date.';
        }

        if (!$errors) {
            $tasks[] = [
                'id'         => bin2hex(random_bytes(8)),
                'subject'    => $subject,
                'task'       => $task,
                'date'       => $date,
                'completed'  => false,
                'created_at' => date('c'),
            ];
            // Sort by date then subject
            usort($tasks, function ($a, $b) {
                $cmp = strcmp($a['date'], $b['date']);
                if ($cmp !== 0) return $cmp;
                return strcmp($a['subject'], $b['subject']);
            });
            save_tasks($tasks);
            $info = 'Task added!';
            // Prevent resubmission
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
    }
}

// Handle GET actions (toggle / delete / clear)
$action = $_GET['action'] ?? '';
if ($action && isset($_GET['id'])) {
    $id = $_GET['id'];
}

if ($action === 'toggle' && !empty($id)) {
    foreach ($tasks as &$t) {
        if ($t['id'] === $id) {
            $t['completed'] = !$t['completed'];
            break;
        }
    }
    unset($t);
    save_tasks($tasks);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

if ($action === 'delete' && !empty($id)) {
    $tasks = array_values(array_filter($tasks, fn($t) => $t['id'] !== $id));
    save_tasks($tasks);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

if ($action === 'clear_completed') {
    $tasks = array_values(array_filter($tasks, fn($t) => empty($t['completed'])));
    save_tasks($tasks);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Simple stats
$total = count($tasks);
$done  = count(array_filter($tasks, fn($t) => !empty($t['completed'])));
$todo  = $total - $done;

?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Student Planner</title>
  <style>
    :root{
      --bg: #0f172a;         /* slate-900 */
      --card: #111827;       /* gray-900 */
      --muted: #94a3b8;      /* slate-400 */
      --text: #e5e7eb;       /* gray-200 */
      --accent: #22d3ee;     /* cyan-400 */
      --accent-2: #34d399;   /* emerald-400 */
      --danger: #f87171;     /* red-400 */
      --warning: #fbbf24;    /* amber-400 */
      --ok: #86efac;         /* green-300 */
      --border: #1f2937;     /* gray-800 */
      --shadow: rgba(0,0,0,.35);
      --radius: 16px;
    }
    * { box-sizing: border-box; }
    body{
      margin:0; padding:24px; font-family: system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Cantarell, Noto Sans, "Helvetica Neue", Arial, "Apple Color Emoji", "Segoe UI Emoji";
      background: radial-gradient(1200px 600px at 20% -10%, #0b1024, transparent 60%),
                  radial-gradient(1000px 500px at 80% 0%, #061229, transparent 55%),
                  var(--bg);
      color: var(--text);
    }
    .container{ max-width: 960px; margin: 0 auto; }
    header{
      display:flex; align-items:center; justify-content:space-between; gap:16px; margin-bottom:20px;
    }
    .title{
      font-size: clamp(24px, 3vw, 34px); font-weight: 800; letter-spacing: .3px;
      display:flex; align-items:center; gap:12px;
    }
    .pill{ padding: 6px 10px; border:1px solid var(--border); border-radius: 999px; font-size: 12px; color: var(--muted); }

    .card{
      background: linear-gradient(180deg, rgba(255,255,255,.02), rgba(255,255,255,.01));
      border: 1px solid var(--border); border-radius: var(--radius); box-shadow: 0 10px 30px var(--shadow);
    }
    .grid{ display:grid; grid-template-columns: 1fr; gap:18px; }
    @media (min-width: 860px){ .grid{ grid-template-columns: 360px 1fr; } }

    form{
      display:grid; gap:12px; padding:18px;
    }
    label{ font-size: 13px; color: var(--muted); margin-bottom: 4px; display:block; }
    input[type="text"], textarea, input[type="date"]{
      width:100%; padding:12px 14px; border-radius: 12px; border:1px solid var(--border); background:#0b1020; color:var(--text);
      outline:none; transition: border-color .2s, box-shadow .2s;
    }
    textarea{ min-height: 92px; resize: vertical; }
    input:focus, textarea:focus{ border-color: var(--accent); box-shadow: 0 0 0 3px rgba(34,211,238,.15); }

    .actions{ display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
    .btn{
      appearance:none; border:none; cursor:pointer; padding:11px 14px; border-radius: 12px; font-weight: 600; color:#031018;
      background: linear-gradient(180deg, var(--accent), #11a7c4); box-shadow: 0 10px 20px rgba(34,211,238,.25);
    }
    .btn.secondary{ background: linear-gradient(180deg, #374151, #1f2937); color: var(--text); box-shadow: none; }
    .btn.danger{ background: linear-gradient(180deg, #ef4444, #b91c1c); color: #fff; }

    .table-wrap{ padding: 8px; }
    table{ width:100%; border-collapse: collapse; }
    th, td{ text-align:left; padding:14px; border-bottom:1px dashed #1e293b; vertical-align: top; }
    th{ font-size: 12px; color: var(--muted); font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
    tr:hover td{ background: rgba(255,255,255,.02); }

    .badge{ display:inline-block; padding:6px 10px; border-radius: 999px; font-size:12px; border:1px solid var(--border); }
    .badge.ok{ background: rgba(134,239,172,.12); color: #bbf7d0; border-color: rgba(134,239,172,.35); }
    .badge.warn{ background: rgba(251,191,36,.10); color: #fde68a; border-color: rgba(251,191,36,.35); }
    .badge.danger{ background: rgba(248,113,113,.10); color: #fecaca; border-color: rgba(248,113,113,.35); }
    .badge.gray{ background: rgba(148,163,184,.10); color: #cbd5e1; border-color: rgba(148,163,184,.35); }

    .row-actions{ display:flex; gap:8px; }
    .link{ color: #7dd3fc; text-decoration: none; font-weight: 600; }
    .link:hover{ text-decoration: underline; }

    .notice{ margin-top:6px; color: #a7f3d0; font-size: 13px; }
    .errors{ margin:0; padding:8px 12px; list-style:none; border:1px solid #7f1d1d; background:#450a0a; color:#fecaca; border-radius: 12px; }

    footer{ margin-top: 22px; text-align:center; color: var(--muted); font-size: 12px; }
  </style>
</head>
<body>
<div class="container">
  <header>
    <div class="title">📚 Student Planner <span class="pill"><?=h(date('M j, Y'))?></span></div>
    <div class="pill">Total: <?=$total?> · To do: <?=$todo?> · Done: <?=$done?></div>
  </header>

  <div class="grid">
    <!-- Add Task Card -->
    <section class="card">
      <form method="post" autocomplete="on">
        <input type="hidden" name="action" value="add" />
        <input type="hidden" name="token" value="<?=h($token)?>" />

        <div>
          <label for="subject">Subject</label>
          <input type="text" id="subject" name="subject" placeholder="e.g., Mathematics" value="<?=h($_POST['subject'] ?? '')?>" required />
        </div>
        <div>
          <label for="task">Task</label>
          <textarea id="task" name="task" placeholder="e.g., Complete exercises 5–10 on page 42" required><?=h($_POST['task'] ?? '')?></textarea>
        </div>
        <div>
          <label for="date">Due Date</label>
          <input type="date" id="date" name="date" value="<?=h($_POST['date'] ?? '')?>" required />
        </div>

        <?php if ($errors): ?>
          <ul class="errors">
            <?php foreach ($errors as $e): ?><li><?=h($e)?></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($info): ?><div class="notice"><?=h($info)?></div><?php endif; ?>

        <div class="actions">
          <button class="btn" type="submit">➕ Add Task</button>
          <?php if ($done > 0): ?>
          <a class="btn secondary" href="?action=clear_completed" onclick="return confirm('Remove all completed tasks?');">🧹 Clear Completed</a>
          <?php endif; ?>
        </div>
      </form>
    </section>

    <!-- List Card -->
    <section class="card table-wrap">
      <?php if ($total === 0): ?>
        <div style="padding:18px; color: var(--muted);">No tasks yet. Add your first task on the left ✨</div>
      <?php else: ?>
        <table>
          <thead>
            <tr>
              <th style="width: 18%">Subject</th>
              <th>Task</th>
              <th style="width: 16%">Due</th>
              <th style="width: 14%">Status</th>
              <th style="width: 16%">Actions</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($tasks as $t):
            $due = $t['date'];
            $now = date('Y-m-d');
            $badgeClass = 'gray';
            $label = $t['completed'] ? 'Completed' : 'Pending';

            if (!$t['completed']) {
                if ($due < $now) { $badgeClass = 'danger'; $label = 'Overdue'; }
                elseif ($due === $now) { $badgeClass = 'warn'; $label = 'Due Today'; }
                else { $badgeClass = 'ok'; $label = 'Upcoming'; }
            }
          ?>
            <tr>
              <td><strong><?=h($t['subject'])?></strong></td>
              <td><?=nl2br(h($t['task']))?></td>
              <td><span class="badge <?=h($badgeClass)?>"><?=h(date('M j, Y', strtotime($due)))?></span></td>
              <td><?= $t['completed'] ? '<span class="badge gray">Completed</span>' : '<span class="badge warn">'.h($label).'</span>' ?></td>
              <td>
                <div class="row-actions">
                  <a class="link" href="?action=toggle&id=<?=h($t['id'])?>"><?= $t['completed'] ? '↩️ Mark Pending' : '✅ Mark Done' ?></a>
                  <a class="link" href="?action=delete&id=<?=h($t['id'])?>" onclick="return confirm('Delete this task?');">🗑️ Delete</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>
  </div>

  <footer>
    <p>Data stored locally in <code>data.json</code>. Keep this file if you want to preserve your tasks when updating the app.</p>
  </footer>
</div>
</body>
</html>
