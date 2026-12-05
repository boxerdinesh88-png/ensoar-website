<?php
// Automatic birthday wishes for employees, using the Date of Birth from their Personnel Information Form.
// InfinityFree has no reliable cron, so birthday_maybe_run() is called on normal page visits: after 9 AM (India time)
// the first visit of each hour checks today's birthdays and emails anyone not wished yet this year.
// Visitors never wait for it: it runs after the page is sent.
require_once __DIR__ . '/employees.php';
require_once __DIR__ . '/mailer.php';

const BIRTHDAY_FROM_HOUR = 9;

/** Active employees whose birthday is $today (Y-m-d). Feb 29 birthdays are celebrated on Feb 28 in other years. */
function birthday_list(string $today): array {
    $md = substr($today, 5);
    $leap = (bool)date('L', strtotime($today));
    $out = [];
    foreach (emp_all() as $e) {
        if (empty($e['active'])) continue;
        $form = emp_form($e);
        $dob = $form['dob'] ?? '';
        if (!preg_match('/^\d{4}-(\d{2}-\d{2})$/', $dob, $m)) continue;
        $bday = $m[1] === '02-29' && !$leap ? '02-28' : $m[1];
        if ($bday !== $md) continue;
        $out[] = [
            'id' => $e['id'],
            'name' => emp_name($e, $form),
            'email' => ($form['email'] ?? '') !== '' ? $form['email'] : ($e['contact_email'] ?? ''),
            'mobile' => ($form['mobile'] ?? '') !== '' ? $form['mobile'] : ($e['contact_mobile'] ?? ''),
            'designation' => $e['designation'] ?? '',
            'age' => (int)substr($today, 0, 4) - (int)substr($dob, 0, 4),
        ];
    }
    return $out;
}

/** Birthday card email: [plain text, HTML]. */
function birthday_mail(string $name): array {
    $first = explode(' ', trim($name))[0] ?: $name;
    $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $text = "Dear $first,\n\nWishing you a very Happy Birthday! \u{1F382}\n\n"
          . "Thank you for being a valued part of the " . SITE_NAME . " family. May this year bring you good health, happiness and success in everything you do.\n\n"
          . "Have a wonderful day!\n\nWarm wishes,\nTeam " . SITE_NAME;
    $html = '<!DOCTYPE html><html><body style="margin:0;background:#f5f7fb;font-family:Segoe UI,Arial,sans-serif">'
      . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;padding:28px 12px"><tr><td align="center">'
      . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 8px 30px rgba(11,46,102,.12)">'
      . '<tr><td style="background:#ffffff;padding:22px 28px;border-bottom:4px solid #f5a524"><img src="' . SITE_URL . '/img/logo.png" alt="' . $e(SITE_NAME) . '" height="38" style="display:block;height:38px"></td></tr>'
      . '<tr><td align="center" style="background:linear-gradient(135deg,#0b2e66,#061a3d);background-color:#0b2e66;padding:40px 28px 36px;color:#fff">'
      . '<div style="font-size:58px;line-height:1">&#127874;</div>'
      . '<div style="font-size:14px;letter-spacing:3px;text-transform:uppercase;color:#f5a524;font-weight:700;margin-top:14px">Wishing you a</div>'
      . '<div style="font-size:36px;font-weight:800;margin-top:4px">Happy Birthday!</div>'
      . '<div style="font-size:24px;font-weight:700;color:#f5a524;margin-top:6px">' . $e($first) . '</div>'
      . '<div style="font-size:22px;margin-top:14px;letter-spacing:6px">&#127880; &#127881; &#127873;</div></td></tr>'
      . '<tr><td style="padding:30px 32px 10px;text-align:center"><p style="font-size:16px;color:#2b3550;line-height:1.7;margin:0">'
      . 'Thank you for being a valued part of the <b>' . $e(SITE_NAME) . '</b> family. May this year bring you good health, happiness and success in everything you do.</p>'
      . '<p style="font-size:16px;color:#2b3550;line-height:1.7;margin:16px 0 0">Have a wonderful day!</p></td></tr>'
      . '<tr><td style="padding:14px 32px 32px;text-align:center"><div style="display:inline-block;border-top:2px solid #f5a524;padding-top:12px;font-size:15px;color:#061a3d">'
      . 'Warm wishes,<br><b>Team ' . $e(SITE_NAME) . '</b></div></td></tr>'
      . '<tr><td style="background:#f5f7fb;padding:16px 28px;font-size:12px;color:#8191b3;text-align:center">' . $e(SITE_NAME) . ' &middot; ' . $e(PHONE) . ' &middot; ' . $e(EMAIL) . '</td></tr>'
      . '</table></td></tr></table></body></html>';
    return [$text, $html];
}

/**
 * Sends today's wishes once per employee per year. Safe to call often: it does real work at most once an hour, after 9 AM.
 */
function birthday_run(bool $force = false): array {
    $today = date('Y-m-d');
    $year = substr($today, 0, 4);
    if (!$force && (int)date('G') < BIRTHDAY_FROM_HOUR) return [[], store('birthday_log')];
    $go = false;
    store('birthday_log', function ($d) use ($force, &$go) {   // claim this hour so only one visit does the work
        if (!$force && isset($d['last_check']) && $d['last_check'] > time() - 3600) return $d;
        $d['last_check'] = time();
        $go = true;
        return $d;
    });
    if (!$go) return [[], store('birthday_log')];
    $people = birthday_list($today);
    $log = store('birthday_log');
    $sent_now = [];
    foreach ($people as $p) {
        if (!empty($log['sent'][$year][$p['id']]) || !filter_var($p['email'], FILTER_VALIDATE_EMAIL)) continue;
        [$txt, $html] = birthday_mail($p['name']);
        if (send_mail($p['email'], 'Happy Birthday, ' . (explode(' ', trim($p['name']))[0] ?: $p['name']) . '! 🎂', $txt, EMAIL, null, $html)) {
            $sent_now[] = $p;
            store('birthday_log', function ($d) use ($year, $p) {
                $d['sent'][$year][$p['id']] = time();
                foreach (array_keys($d['sent']) as $y) if ($y < $year - 1) unset($d['sent'][$y]); // keep only recent years
                return $d;
            });
        }
    }
    return [$people, store('birthday_log')];
}

/** Called from page footers: schedules the check to run after the page has been sent to the visitor. */
function birthday_maybe_run(): void {
    if ((int)date('G') < BIRTHDAY_FROM_HOUR) return;
    $log = store('birthday_log');
    if (isset($log['last_check']) && $log['last_check'] > time() - 3600) return; // cheap exit for almost every visit
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); // let the visitor's page finish loading first
        ignore_user_abort(true);
        try { birthday_run(); } catch (Throwable $e) { error_log('Ensoar birthdays: ' . $e->getMessage()); }
    });
}
