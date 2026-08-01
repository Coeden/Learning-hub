<?php
/**
 * UKLOOLE — Certification / Job Applicant Assessment
 * Auto-graded multiple-choice exam (40 questions, 80% pass mark).
 * Source paper: Assessment_QuestionPaper_AnswerKey.docx
 *
 * Two tracks share this one page:
 *   track=certificate (default) — public Customer Service Mastery cert
 *   track=applicant             — internal candidates applying to work
 *                                  at Ukloole. Must watch all training
 *                                  videos (real, anti-skip enforced)
 *                                  before the assessment unlocks.
 */
require_once __DIR__ . '/security.php';
session_start();

$questions = require __DIR__ . '/assessment_questions.php';
$track = (($_GET['track'] ?? '') === 'applicant') ? 'applicant' : 'certificate';

// Applicant track: identity (name/email/referral) must be captured BEFORE any
// video is shown, so every video-watch and the final submission are tied to
// a known person from the start — not just typed in at the very end.
$identity = null;
if ($track === 'applicant') {
    if (isset($_GET['restart'])) {
        unset($_SESSION['applicant_identity'], $_SESSION['applicant_videos_watched']);
        header('Location: /assessment?track=applicant');
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['step'] ?? '') === 'identity') {
        if (!csrf_check()) {
            http_response_code(403);
            die('Invalid session. Please reload the page and try again.');
        }
        $id_name = trim((string)($_POST['full_name'] ?? ''));
        $id_email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
        $id_ref  = trim((string)($_POST['referral_source'] ?? ''));
        if ($id_name === '' || strlen($id_name) > 120 || !$id_email) {
            $identity_error = 'Please enter your full name and a valid email address.';
        } else {
            $_SESSION['applicant_identity'] = [
                'full_name' => $id_name,
                'email'     => $id_email,
                'referral'  => substr($id_ref, 0, 150),
            ];
            // Redirect (POST -> GET) so a page refresh can't resubmit the identity step
            header('Location: /assessment?track=applicant');
            exit;
        }
    }
    $identity = $_SESSION['applicant_identity'] ?? null;
}

// On GET, if the user just finished, the result page is rendered by assessment-submit.php
// then it can redirect back here for "retake" — we just show the form normally.

// Group questions by section for nicer display
$grouped = [];
foreach ($questions as $q) {
    $grouped[$q['sec']][] = $q;
}

// Applicant track: load the training videos (same lessons used on /courses)
// — only once identity is confirmed, since there's no point loading them otherwise.
$lessons = [];
if ($track === 'applicant' && $identity) {
    require __DIR__ . '/db.php';
    $lres = $conn->query("
        SELECT l.id, l.title, l.youtube_id, m.title AS module_title
        FROM course_lessons l
        JOIN course_modules m ON m.id = l.module_id
        WHERE l.is_active = 1 AND m.is_active = 1
        ORDER BY m.sort_order ASC, l.sort_order ASC
    ");
    while ($row = $lres->fetch_assoc()) $lessons[] = $row;
    $conn->close();
}
$lesson_ids_json = json_encode(array_map(fn($l) => (int)$l['id'], $lessons));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-8RH12T08CY"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-8RH12T08CY');
</script>
  <meta charset="UTF-8">
  <link rel="icon" href="/logo.png" type="image/png">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Certification Assessment — Ukloole</title>
  <meta name="description" content="Take the official Ukloole Customer Service Mastery certification assessment. 40 questions, 80% pass mark, automatic grading.">
  <link rel="stylesheet" href="/style.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    .assess-wrap { max-width: 820px; margin: 0 auto; padding: 0 20px 60px; }
    .assess-intro { background:white; border:1px solid var(--border); border-radius:16px; padding:28px; box-shadow:var(--shadow); margin-bottom:24px; }
    .assess-intro h2 { font-family:'EB Garamond',serif; color:var(--secondary); font-size:1.5rem; margin-bottom:10px; }
    .assess-intro ul { margin:14px 0 0 22px; color:var(--muted); font-size:.92rem; line-height:1.85; }
    .assess-meta { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:12px; margin-top:18px; }
    .meta-pill { background:#F0F4FA; border-radius:10px; padding:10px 14px; text-align:center; }
    .meta-pill strong { display:block; font-size:1.15rem; color:var(--secondary); font-family:'EB Garamond',serif; }
    .meta-pill span { font-size:.74rem; color:var(--muted); text-transform:uppercase; letter-spacing:.05em; font-weight:700; }

    .candidate-form { background:white; border:1px solid var(--border); border-radius:16px; padding:24px; box-shadow:var(--shadow); margin-bottom:24px; }
    .candidate-form .row { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    .candidate-form label { display:block; font-size:.82rem; font-weight:700; color:var(--secondary); margin-bottom:6px; }
    .candidate-form input { width:100%; padding:12px 14px; border:2px solid var(--border); border-radius:10px; font-family:inherit; font-size:.95rem; outline:none; transition:border .15s; }
    .candidate-form input:focus { border-color:var(--primary); }

    .section-title-q { font-family:'EB Garamond',serif; color:var(--primary); font-size:1.25rem; margin:30px 0 14px; padding-bottom:8px; border-bottom:2px solid var(--gold, #C9A84C); }
    .question-card { background:white; border:1px solid var(--border); border-radius:14px; padding:20px; box-shadow:var(--shadow); margin-bottom:14px; }
    .question-card .qnum { display:inline-block; background:var(--primary); color:white; font-weight:700; font-size:.78rem; padding:3px 10px; border-radius:12px; margin-bottom:10px; }
    .question-card .qtext { color:var(--secondary); font-weight:600; margin-bottom:14px; line-height:1.55; }
    .opts { display:flex; flex-direction:column; gap:8px; }
    .opt { display:flex; gap:10px; align-items:flex-start; padding:11px 14px; border:2px solid var(--border); border-radius:10px; cursor:pointer; transition:all .15s; }
    .opt:hover { border-color:var(--primary); background:#F8FAFF; }
    .opt input { margin-top:3px; accent-color:var(--primary); flex-shrink:0; }
    .opt span { color:var(--text, #1A2D5A); font-size:.92rem; line-height:1.5; }
    .opt input:checked + span { color:var(--primary); font-weight:600; }

    .submit-row { background:linear-gradient(135deg,var(--primary),var(--secondary)); border-radius:18px; padding:28px; color:white; text-align:center; margin-top:24px; }
    .submit-row h3 { font-family:'EB Garamond',serif; font-size:1.5rem; margin-bottom:8px; }
    .submit-row p { color:rgba(255,255,255,.8); margin-bottom:18px; font-size:.92rem; }
    .submit-row button { background:white; color:var(--primary); border:none; padding:14px 36px; border-radius:12px; font-family:inherit; font-weight:700; font-size:1rem; cursor:pointer; transition:transform .15s; }
    .submit-row button:hover { transform:translateY(-2px); }

    .progress-bar { position:sticky; top:0; z-index:50; background:white; padding:12px 20px; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; box-shadow:0 2px 10px rgba(0,0,0,.04); }
    .progress-bar .label { font-size:.82rem; color:var(--muted); font-weight:600; }
    .progress-bar .count strong { color:var(--primary); }
    .progress-track { flex:1; max-width:300px; margin:0 16px; height:6px; background:var(--border); border-radius:3px; overflow:hidden; }
    .progress-fill { height:100%; width:0; background:linear-gradient(90deg,var(--primary),var(--gold,#C9A84C)); transition:width .25s; }
    @media(max-width:600px){
      .candidate-form .row { grid-template-columns:1fr; }
      .progress-bar { flex-wrap:wrap; gap:8px; }
      .progress-track { order:3; flex-basis:100%; max-width:none; margin:6px 0 0; }
    }

    .track-switch { max-width:820px; margin:18px auto 0; padding:0 20px; display:flex; gap:10px; }
    .track-switch a { flex:1; text-align:center; padding:12px 16px; border-radius:12px; border:2px solid var(--border); text-decoration:none; font-weight:700; font-size:.88rem; color:var(--muted); transition:all .15s; }
    .track-switch a.active { background:linear-gradient(135deg,var(--primary),var(--secondary)); color:white; border-color:transparent; }
    .track-switch a:not(.active):hover { border-color:var(--primary); color:var(--primary); }

    .gate-wrap { background:white; border:1px solid var(--border); border-radius:16px; padding:24px; box-shadow:var(--shadow); margin-bottom:24px; }
    .gate-wrap h2 { font-family:'EB Garamond',serif; color:var(--secondary); font-size:1.4rem; margin-bottom:6px; }
    .gate-wrap > p { color:var(--muted); font-size:.9rem; margin-bottom:18px; }
    .gate-progress { display:flex; align-items:center; gap:12px; background:#F0F4FA; border-radius:10px; padding:12px 16px; margin-bottom:18px; }
    .gate-progress .track-fill { flex:1; height:8px; background:var(--border); border-radius:4px; overflow:hidden; }
    .gate-progress .track-fill i { display:block; height:100%; width:0; background:linear-gradient(90deg,var(--primary),var(--gold,#C9A84C)); transition:width .3s; }
    .gate-progress strong { color:var(--primary); white-space:nowrap; font-size:.85rem; }
    .video-item { border:1px solid var(--border); border-radius:12px; margin-bottom:12px; overflow:hidden; }
    .video-item .vh { display:flex; align-items:center; gap:10px; padding:12px 16px; background:#F8FAFF; cursor:pointer; }
    .video-item .vh .check { width:22px; height:22px; border-radius:50%; border:2px solid var(--border); flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:.7rem; color:transparent; }
    .video-item.done .vh .check { background:#16a34a; border-color:#16a34a; color:white; }
    .video-item .vh .vt { font-weight:600; color:var(--secondary); font-size:.9rem; flex:1; }
    .video-item .vh .vm { font-size:.72rem; color:var(--muted); text-transform:uppercase; letter-spacing:.04em; }
    .video-item .vbody { display:none; padding:14px; }
    .video-item.open .vbody { display:block; }
    .video-item .yt-wrap { position:relative; padding-bottom:56.25%; height:0; border-radius:10px; overflow:hidden; background:#000; }
    .video-item .yt-wrap iframe, .video-item .yt-wrap > div.yt-player-mount { position:absolute; inset:0; width:100%; height:100%; }
    .yt-placeholder { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; gap:8px; color:rgba(255,255,255,.75); font-size:.9rem; font-weight:600; }
    .yt-placeholder i { font-size:1.4rem; }
    .video-item .vnote { font-size:.78rem; color:var(--muted); margin-top:8px; }

    .locked-wrap { position:relative; }
    .locked-wrap.is-locked .locked-overlay { display:flex; }
    .locked-overlay { display:none; position:absolute; inset:0; background:rgba(255,255,255,.92); backdrop-filter:blur(2px); z-index:10; align-items:center; justify-content:center; text-align:center; border-radius:16px; flex-direction:column; gap:10px; padding:24px; }
    .locked-overlay i { font-size:2rem; color:var(--muted); }
    .locked-overlay p { color:var(--muted); font-weight:600; max-width:320px; }
    .locked-wrap.is-locked .candidate-form,
    .locked-wrap.is-locked form > *:not(.candidate-form) { filter:blur(3px); pointer-events:none; user-select:none; }
  </style>
</head>
<body>

  <!-- NAVBAR -->
  <nav class="navbar">
    <div class="container">
      <a href="/" class="navbar-brand">
        <img src="/logo.png" alt="Ukloole Logo"><span>Ukloole</span>
      </a>
      <ul class="nav-links">
        <li><a href="/">Home</a></li>
        <li><a href="/courses">Course</a></li>
        <li><a href="/resources">Materials</a></li>
        <li><a href="/community">Guidance</a></li>
      </ul>
      <div class="nav-actions">
        <button class="hamburger" id="hamburger" aria-label="Toggle menu" aria-expanded="false">
          <span></span><span></span><span></span>
        </button>
      </div>
    </div>
  </nav>

  <div class="mobile-menu" id="mobile-menu">
    <a href="/">Home</a>
    <a href="/courses">Course</a>
    <a href="/resources">Materials</a>
    <a href="/community">Guidance</a>
  </div>

  <!-- PAGE HEADER -->
  <section class="page-header">
    <div class="container">
      <span class="badge"><?= $track === 'applicant' ? 'Ukloole Job Application' : 'Official Assessment' ?></span>
      <?php if ($track === 'applicant'): ?>
        <h1>Job Applicant Training &amp; Assessment</h1>
        <p>Watch all training videos, then pass the assessment.<br> Once you pass, our team will review you for an interview.</p>
      <?php else: ?>
        <h1>Customer Service Mastery — Certification Assessment</h1>
        <p>Covering Modules 1 &amp; 2.<br>Pass mark: 80%. Your result is graded automatically.</p>
      <?php endif; ?>
    </div>
  </section>

  </div>

  <?php if ($track === 'applicant' && !$identity): ?>
    <div class="assess-wrap" style="padding-top:20px;">
      <div class="candidate-form" style="max-width:520px;margin:0 auto;">
        <h2 style="font-family:'EB Garamond',serif;color:var(--secondary);font-size:1.4rem;margin-bottom:6px;"><i class="fas fa-user-pen" style="color:var(--primary);"></i> Start Your Application</h2>
        <p style="color:var(--muted);font-size:.9rem;margin-bottom:18px;">Tell us who you are first — this is how we tie your training and assessment to your application.</p>
        <?php if (!empty($identity_error)): ?>
          <div style="background:#fee2e2;color:#b91c1c;padding:10px 14px;border-radius:10px;font-size:.85rem;margin-bottom:14px;"><?= htmlspecialchars($identity_error) ?></div>
        <?php endif; ?>
        <form method="POST" action="/assessment?track=applicant">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="identity">
          <div class="row" style="grid-template-columns:1fr;gap:14px;">
            <div>
              <label for="full_name">Full Name</label>
              <input type="text" id="full_name" name="full_name" required maxlength="120" placeholder="e.g. Aisha Bello" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
            </div>
            <div>
              <label for="email">Email Address</label>
              <input type="email" id="email" name="email" required maxlength="190" placeholder="you@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>
            <div>
              <label for="referral_source">How did you hear about Ukloole?</label>
              <input type="text" id="referral_source" name="referral_source" maxlength="150" placeholder="e.g. LinkedIn, a friend, Twitter/X" value="<?= htmlspecialchars($_POST['referral_source'] ?? '') ?>">
            </div>
          </div>
          <button type="submit" style="margin-top:20px;width:100%;background:linear-gradient(135deg,var(--primary),var(--secondary));color:white;border:none;padding:14px;border-radius:12px;font-family:inherit;font-weight:700;font-size:1rem;cursor:pointer;">
            Continue to Training Videos <i class="fas fa-arrow-right"></i>
          </button>
        </form>
      </div>
    </div>
  <?php else: ?>

  <?php if ($track === 'applicant' && $identity): ?>
    <div class="track-switch" style="max-width:820px;">
      <div style="flex:1;background:#F0F4FA;border-radius:12px;padding:12px 16px;font-size:.85rem;color:var(--secondary);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
        <span><i class="fas fa-circle-check" style="color:#16a34a;"></i> Applying as <strong><?= htmlspecialchars($identity['full_name']) ?></strong> (<?= htmlspecialchars($identity['email']) ?>)</span>
        <a href="/assessment?track=applicant&restart=1" style="color:var(--muted);text-decoration:underline;">Not you? Start over</a>
      </div>
    </div>
  <?php endif; ?>

  <!-- PROGRESS BAR -->
  <div class="progress-bar" id="progress-bar">
    <span class="label">Progress</span>
    <span class="count"><strong id="answered-count">0</strong> / <?= count($questions) ?> answered</span>
    <div class="progress-track"><div class="progress-fill" id="progress-fill"></div></div>
  </div>

  <div class="assess-wrap">

    <?php if ($track === 'applicant'): ?>
    <div class="gate-wrap">
      <h2><i class="fas fa-graduation-cap" style="color:var(--primary);"></i> Training Videos</h2>
      <p>Watch each video below in full — the assessment further down unlocks once you've genuinely watched all of them. Jumping ahead resets to where you last watched.</p>
      <div class="gate-progress">
        <strong id="gate-count">0 / <?= count($lessons) ?> watched</strong>
        <div class="track-fill"><i id="gate-fill"></i></div>
      </div>
      <?php foreach ($lessons as $i => $l): ?>
        <div class="video-item" id="video-item-<?= (int)$l['id'] ?>" data-lesson-id="<?= (int)$l['id'] ?>">
          <div class="vh" onclick="toggleVideo(<?= (int)$l['id'] ?>)">
            <span class="check"><i class="fas fa-check"></i></span>
            <span class="vt"><?= $i + 1 ?>. <?= htmlspecialchars($l['title']) ?></span>
            <span class="vm"><?= htmlspecialchars($l['module_title']) ?></span>
          </div>
          <div class="vbody">
            <div class="yt-wrap" id="yt-player-<?= (int)$l['id'] ?>" data-video-id="<?= htmlspecialchars($l['youtube_id']) ?>">
              <div class="yt-placeholder"><i class="fas fa-play-circle"></i> Click to load video</div>
            </div>
            <p class="vnote">Watch to the end to mark this video complete.</p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="assess-intro">
      <h2><i class="fas fa-circle-info" style="color:var(--primary);"></i> <?= $track === 'applicant' ? 'About the assessment' : 'Before you start' ?></h2>
      <?php if ($track === 'applicant'): ?>
        <p style="color:var(--muted);">Once every video above is watched, this section unlocks. Read each question carefully and select the BEST answer. You may only submit once per session.</p>
        <ul>
          <li>40 multiple-choice questions covering Modules 1 &amp; 2</li>
          <li><strong>Pass mark: 80%</strong> (32 of 40 correct)</li>
          <li>If you pass, you'll receive an applicant ID and our team will reach out to schedule an interview</li>
        </ul>
      <?php else: ?>
        <p style="color:var(--muted);">Read each question carefully. Select the BEST answer. You may only submit once per session — answers are graded instantly and your score is sent to our admin team.</p>
        <ul>
          <li>40 multiple-choice questions covering Modules 1 &amp; 2</li>
          <li>Each correct answer = 1 mark (40 marks total)</li>
          <li><strong>Pass mark: 80%</strong> (32 of 40 correct)</li>
          <li>You will see your result immediately after submitting</li>
          <li>If you pass, your candidate record and certificate code are created automatically</li>
        </ul>
      <?php endif; ?>
      <div class="assess-meta">
        <div class="meta-pill"><strong>40</strong><span>Questions</span></div>
        <div class="meta-pill"><strong>80%</strong><span>Pass Mark</span></div>
        <div class="meta-pill"><strong>~30 min</strong><span>Suggested Time</span></div>
        <div class="meta-pill"><strong>Auto</strong><span>Graded</span></div>
      </div>
    </div>

    <form method="POST" action="/assessment-submit" id="assess-form" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="track" value="<?= htmlspecialchars($track) ?>">

      <div class="<?= $track === 'applicant' ? 'locked-wrap is-locked' : '' ?>" id="gated-content">
        <?php if ($track === 'applicant'): ?>
        <div class="locked-overlay">
          <i class="fas fa-lock"></i>
          <p>Finish watching all training videos above to unlock the application form and assessment.</p>
        </div>
        <?php endif; ?>

      <?php if ($track === 'applicant'): ?>
        <input type="hidden" name="full_name" value="<?= htmlspecialchars($identity['full_name']) ?>">
        <input type="hidden" name="email" value="<?= htmlspecialchars($identity['email']) ?>">
        <input type="hidden" name="referral_source" value="<?= htmlspecialchars($identity['referral']) ?>">
      <?php else: ?>
      <div class="candidate-form">
        <div class="row">
          <div>
            <label for="full_name">Full Name (as it should appear on your certificate)</label>
            <input type="text" id="full_name" name="full_name" required maxlength="120" placeholder="e.g. Aisha Bello">
          </div>
          <div>
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" required maxlength="190" placeholder="you@example.com">
          </div>
        </div>
      </div>
      <?php endif; ?>

      <?php $qnum = 0; foreach ($grouped as $sec => $qs): ?>
        <h3 class="section-title-q"><?= htmlspecialchars($sec) ?></h3>
        <?php foreach ($qs as $q): $qnum++; ?>
          <div class="question-card" data-qid="<?= $q['id'] ?>">
            <div class="qnum">Question <?= $qnum ?></div>
            <div class="qtext"><?= htmlspecialchars($q['q']) ?></div>
            <div class="opts">
              <?php foreach ($q['opts'] as $letter => $text): ?>
                <label class="opt">
                  <input type="radio" name="q[<?= $q['id'] ?>]" value="<?= $letter ?>" required>
                  <span><strong><?= $letter ?>.</strong> <?= htmlspecialchars($text) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <div class="submit-row">
        <h3>Ready to submit?</h3>
        <p>Make sure you've answered every question. Once you submit, your score is final.</p>
        <button type="submit" id="submit-btn"<?= $track === 'applicant' ? ' disabled' : '' ?>>
          <i class="fas fa-paper-plane"></i> &nbsp;Submit Assessment
        </button>
      </div>
      </div><!-- /#gated-content -->
    </form>
  </div>

  <?php endif; // end applicant-identity-not-set else branch ?>

  <!-- FOOTER -->
  <footer class="footer">
    <div class="container">
      <div class="footer-grid">
        <div>
          <div class="footer-brand"><img src="/logo.png" alt="Ukloole Logo"><span>Ukloole</span></div>
          <p class="footer-tagline">Tech and Talent For The Modern Business.</p>
          <div class="social-links">
            <a href="https://www.linkedin.com/company/ukloole/" class="social-link"><i class="fab fa-linkedin-in"></i></a>
            <a href="https://www.instagram.com/ukloole/" class="social-link"><i class="fab fa-instagram"></i></a>
            <a href="https://www.facebook.com/ukloole" class="social-link"><i class="fab fa-facebook-f"></i></a>
          </div>
        </div>
        <div>
          <h4 class="footer-title">Quick Links</h4>
          <ul class="footer-links">
            <li><a href="/verify">Verify Certificate</a></li>
            <li><a href="https://www.ukloole.com" target="_blank">B2B Services</a></li>
            <li><a href="/privacy" target="_blank">Privacy Policy</a></li>
            <li><a href="/terms" target="_blank">Terms of Service</a></li>
          </ul>
        </div>
        <div>
          <h4 class="footer-title">Contact</h4>
          <div class="footer-contact">
            <a href="mailto:learn@ukloole.com">&#9993; learn@ukloole.com</a>
            <a href="https://wa.me/message/IQZ6JVHJGNETE1">&#128172; WhatsApp: +234 810 159 3648</a>
          </div>
        </div>
      </div>
      <div class="footer-bottom">&copy; 2026 Ukloole. All rights reserved.</div>
    </div>
  </footer>

  <script src="/index.js"></script>
  <script>
    (function(){
      const form = document.getElementById('assess-form');
      const fill = document.getElementById('progress-fill');
      const counter = document.getElementById('answered-count');
      const total = <?= count($questions) ?>;

      function updateProgress() {
        const answered = new Set();
        form.querySelectorAll('input[type=radio]:checked').forEach(i => answered.add(i.name));
        counter.textContent = answered.size;
        fill.style.width = ((answered.size / total) * 100) + '%';
      }
      form.addEventListener('change', updateProgress);

      form.addEventListener('submit', function(e){
        const answered = new Set();
        form.querySelectorAll('input[type=radio]:checked').forEach(i => answered.add(i.name));
        if (answered.size < total) {
          if (!confirm('You have only answered ' + answered.size + ' of ' + total + ' questions. Unanswered questions will be marked wrong. Submit anyway?')) {
            e.preventDefault();
            return false;
          }
        }
        const btn = document.getElementById('submit-btn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> &nbsp;Grading...';
      });
    })();
  </script>

  <?php if ($track === 'applicant'): ?>
  <script>
    // ---- Applicant training-video gate ----
    // Enforces "must watch, no skipping ahead" using the YouTube IFrame API.
    // A video only counts as watched once ~90% of it has been played through
    // (not just scrubbed to). That confirmation is also sent to the server
    // (mark-video-progress.php), which assessment-submit.php checks again —
    // so this can't be bypassed by just editing the page.
    const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
    const LESSON_IDS = <?= $lesson_ids_json ?>;
    const watched = new Set();
    const maxTime = {};   // lesson_id -> furthest genuinely-played second
    const players = {};
    let apiReady = false;

    function toggleVideo(id) {
      const item = document.getElementById('video-item-' + id);
      const wasOpen = item.classList.contains('open');
      document.querySelectorAll('.video-item.open').forEach(el => el.classList.remove('open'));
      if (!wasOpen) {
        item.classList.add('open');
        // Players are created lazily, on first open — creating them while
        // hidden (display:none) is what caused the blank black boxes.
        if (apiReady) createPlayer(id);
      }
    }

    function onYouTubeIframeAPIReady() {
      apiReady = true;
      // If the visitor already clicked a video before the API finished loading, create it now.
      document.querySelectorAll('.video-item.open').forEach(function (item) {
        createPlayer(item.dataset.lessonId);
      });
    }

    function createPlayer(lessonId) {
      if (players[lessonId]) return; // already created
      const wrap = document.getElementById('yt-player-' + lessonId);
      if (!wrap) return;
      const videoId = wrap.dataset.videoId;
      if (!videoId) return;
      wrap.innerHTML = '';
      const mount = document.createElement('div');
      mount.className = 'yt-player-mount';
      wrap.appendChild(mount);
      maxTime[lessonId] = maxTime[lessonId] || 0;
      players[lessonId] = new YT.Player(mount, {
        videoId: videoId,
        playerVars: { rel: 0, modestbranding: 1 },
        events: {
          onStateChange: function (e) { onPlayerState(lessonId, e); },
        }
      });
    }

    function onPlayerState(lessonId, e) {
      const player = players[lessonId];
      if (e.data === YT.PlayerState.PLAYING) {
        if (players[lessonId]._poll) clearInterval(players[lessonId]._poll);
        players[lessonId]._poll = setInterval(function () {
          const t = player.getCurrentTime();
          const dur = player.getDuration() || 1;
          // Block skipping ahead: if the viewer seeks past what they've
          // actually watched (+small buffer), snap back.
          if (t > maxTime[lessonId] + 3) {
            player.seekTo(maxTime[lessonId], true);
          } else if (t > maxTime[lessonId]) {
            maxTime[lessonId] = t;
          }
          const pct = (maxTime[lessonId] / dur) * 100;
          if (pct >= 90 && !watched.has(lessonId)) {
            markWatched(lessonId, pct);
          }
        }, 1000);
      }
      if (e.data === YT.PlayerState.ENDED) {
        markWatched(lessonId, 100);
      }
    }

    function markWatched(lessonId, pct) {
      if (watched.has(lessonId)) return;
      fetch('/mark-video-progress.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ _csrf: CSRF_TOKEN, lesson_id: lessonId, watched_pct: pct })
      }).then(r => r.json()).then(function (data) {
        if (data.ok) {
          watched.add(lessonId);
          const item = document.getElementById('video-item-' + lessonId);
          if (item) item.classList.add('done');
          updateGateProgress();
        }
      }).catch(() => {});
    }

    function updateGateProgress() {
      const totalVideos = LESSON_IDS.length;
      document.getElementById('gate-count').textContent = watched.size + ' / ' + totalVideos + ' watched';
      document.getElementById('gate-fill').style.width = ((watched.size / totalVideos) * 100) + '%';
      if (watched.size >= totalVideos) {
        const wrap = document.getElementById('gated-content');
        wrap.classList.remove('is-locked');
        const btn = document.getElementById('submit-btn');
        if (btn) btn.disabled = false;
      }
    }
  </script>
  <script src="https://www.youtube.com/iframe_api"></script>
  <?php endif; ?>
</body>
</html>
