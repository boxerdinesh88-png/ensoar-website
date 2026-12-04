<?php
// Careers: open jobs from the admin (data/jobs.json) and an apply form that saves the CV for admin → Applications.
require __DIR__ . '/includes/store.php';
require __DIR__ . '/includes/mailer.php';
security_headers();

$jobs = array_values(array_filter(store('jobs'), fn($j) => !empty($j['open'])));
$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => '', 'position' => '', 'experience' => '', 'location' => '', 'message' => ''];
if (isset($_GET['job']) && ($j = find_by_id($jobs, (string)$_GET['job']))) $old['position'] = $j['title'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (field('website') !== '') { header('Location: careers.php?sent=1#apply'); exit; } // honeypot: pretend success to bots
    foreach ($old as $k => $v) $old[$k] = field($k, $k === 'message' ? 3000 : 150);
    if ($old['name'] === '') $errors[] = 'Please enter your full name.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[0-9+()\-\s]{7,20}$/', $old['phone'])) $errors[] = 'Please enter a valid phone number.';
    if ($old['position'] === '') $errors[] = 'Please choose the position you are applying for.';

    $file = $_FILES['resume'] ?? null;
    $problem = upload_problem($file, RESUME_MAX);
    $type = '';
    if ($problem === 'none') $errors[] = 'Please attach your resume.';
    elseif ($problem !== '') $errors[] = $problem;
    elseif (!($type = resume_type($file['tmp_name']))) $errors[] = 'Your resume must be a PDF or Word (.doc / .docx) file.';

    if (!$errors && rate_limited('apply', 5, 3600)) $errors[] = 'Too many applications from your connection. Please try again in an hour.';

    if (!$errors) {
        $stored = new_id() . '.' . $type;
        if (!is_dir(RESUME_DIR)) mkdir(RESUME_DIR, 0755, true);
        if (move_uploaded_file($file['tmp_name'], RESUME_DIR . '/' . $stored)) {
            $orig = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
            $app = $old + ['id' => new_id(), 'file' => $stored, 'file_name' => substr($orig, 0, 60) . '.' . $type, 'created' => time(), 'status' => 'new'];
            store('applications', function ($d) use ($app) { array_unshift($d, $app); return $d; });
            // tell the office (failure never blocks the application)
            send_mail(EMAIL, "New job application: {$old['name']} ({$old['position']})",
                "Name: {$old['name']}\nEmail: {$old['email']}\nPhone: {$old['phone']}\nPosition: {$old['position']}\nExperience: {$old['experience']}\nLocation: {$old['location']}\n\n{$old['message']}\n\nCV and status: " . SITE_URL . '/admin/index.php?view=applications', $old['email']);
            header('Location: careers.php?sent=1#apply');
            exit;
        }
        $errors[] = 'We could not save your resume. Please try again or email it to ' . EMAIL . '.';
    }
}

$page = 'careers';
$title = 'Careers at Ensoar | Loan Advisor & Sales Jobs in Ghaziabad & Delhi NCR';
$desc = 'Current job openings at Ensoar Pvt. Ltd., an auto finance DSA in Indirapuram, Ghaziabad. Apply online with your CV.';
require 'includes/header.php';
page_hero('Careers at Ensoar', 'Grow with a fast-moving auto finance team in Delhi NCR. See our openings and apply online.', '1521791136064-7986c2920216', 'Careers');
?>
<section class="bg-soft">
  <div class="wrap">
    <div class="sec-head reveal">
      <span class="eyebrow">Open positions</span>
      <h2>Current openings</h2>
      <p><?= count($jobs) ?> open position<?= count($jobs) === 1 ? '' : 's' ?> · Loan advisors, sales executives, field officers and back-office roles.</p>
    </div>
    <div class="jobs">
<?php if (!$jobs): ?>
      <div class="jobs-empty reveal"><?= icon('users') ?><p>There are no open positions right now. You are welcome to send your resume below and we will contact you when a suitable role opens.</p></div>
<?php endif; ?>
<?php foreach ($jobs as $j): ?>
      <details class="job reveal"<?= ($_GET['job'] ?? '') === $j['id'] ? ' open' : '' ?>>
        <summary>
          <span class="job-title"><?= h($j['title']) ?></span>
          <span class="job-meta">
            <?php if ($j['location'] !== ''): ?><span><?= icon('pin') ?> <?= h($j['location']) ?></span><?php endif; ?>
            <?php if ($j['type'] !== ''): ?><span><?= icon('clock') ?> <?= h($j['type']) ?></span><?php endif; ?>
            <?php if ($j['experience'] !== ''): ?><span><?= icon('bolt') ?> <?= h($j['experience']) ?></span><?php endif; ?>
          </span>
        </summary>
        <div class="job-body">
          <?= rich_text($j['description']) ?>
          <a class="btn btn-accent btn-sm" href="careers.php?job=<?= h($j['id']) ?>#apply">Apply for this role <?= icon('arrow') ?></a>
        </div>
      </details>
<?php endforeach; ?>
    </div>
  </div>
</section>

<section id="apply">
  <div class="wrap split">
    <div class="reveal l">
      <span class="eyebrow">Apply online</span>
      <h2>Submit your resume</h2>
      <p class="lead" style="margin:16px 0 22px">Fill in your details and attach your CV. Our HR team reviews every application and calls shortlisted candidates.</p>
      <ul class="check-list">
        <li><?= icon('check') ?> PDF or Word (.doc / .docx), up to 5 MB</li>
        <li><?= icon('check') ?> Mention your total experience in finance / sales</li>
        <li><?= icon('check') ?> Your details are used only for recruitment</li>
      </ul>
    </div>
    <div class="form-card reveal r">
<?php if (isset($_GET['sent'])): ?>
      <div class="form-done" role="status">
        <svg class="tick" viewBox="0 0 52 52" aria-hidden="true"><circle cx="26" cy="26" r="24"/><path d="M15 27l7 7 15-15"/></svg>
        <h3>Application received</h3>
        <p>Thank you for applying to Ensoar. We will get in touch if your profile matches an opening.</p>
        <a href="careers.php" class="btn btn-outline btn-sm">Back to careers</a>
      </div>
<?php else: ?>
<?php if ($errors): ?>
      <div class="alert err" role="alert"><?php foreach ($errors as $er): ?><div><?= h($er) ?></div><?php endforeach; ?></div>
<?php endif; ?>
      <form method="post" action="careers.php#apply" enctype="multipart/form-data" class="form-grid two">
        <div class="field"><label for="ap-name">Full name *</label><input id="ap-name" name="name" required maxlength="100" value="<?= h($old['name']) ?>" autocomplete="name"></div>
        <div class="field"><label for="ap-email">Email *</label><input id="ap-email" type="email" name="email" required maxlength="150" value="<?= h($old['email']) ?>" autocomplete="email"></div>
        <div class="field"><label for="ap-phone">Phone *</label><input id="ap-phone" type="tel" name="phone" required maxlength="20" value="<?= h($old['phone']) ?>" autocomplete="tel"></div>
        <div class="field"><label for="ap-pos">Position *</label>
          <select id="ap-pos" name="position" required>
            <option value="">Select a position</option>
            <?php foreach ($jobs as $j): ?><option<?= $old['position'] === $j['title'] ? ' selected' : '' ?>><?= h($j['title']) ?></option><?php endforeach; ?>
            <option<?= $old['position'] === 'General application' ? ' selected' : '' ?>>General application</option>
          </select></div>
        <div class="field"><label for="ap-exp">Total experience</label><input id="ap-exp" name="experience" maxlength="30" placeholder="e.g. 2 years" value="<?= h($old['experience']) ?>"></div>
        <div class="field"><label for="ap-loc">Current location</label><input id="ap-loc" name="location" maxlength="100" placeholder="e.g. Ghaziabad" value="<?= h($old['location']) ?>"></div>
        <div class="field full"><label for="ap-msg">Cover note</label><textarea id="ap-msg" name="message" rows="3" maxlength="3000"><?= h($old['message']) ?></textarea></div>
        <label class="field full file-drop">
          <input type="file" name="resume" accept=".pdf,.doc,.docx" required>
          <?= icon('doc') ?><span class="file-name">Attach resume (PDF / DOC / DOCX, max 5 MB) *</span>
        </label>
        <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="field full"><button type="submit" class="btn btn-accent">Submit application <?= icon('arrow') ?></button></div>
      </form>
<?php endif; ?>
    </div>
  </div>
</section>
<?php require 'includes/footer.php'; ?>
