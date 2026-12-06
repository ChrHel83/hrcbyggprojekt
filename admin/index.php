<?php
declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();

set_exception_handler(function (Throwable $exception): void {
    error_log((string) $exception);
    http_response_code(500);
    exit('Ett fel uppstod. Försök igen eller kontakta administratören.');
});

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $page = ''): void
{
    header('Location: index.php' . ($page !== '' ? '?' . $page : ''));
    exit;
}

function renderProjectInformation(array $project, array $textFields, array $dateFields): void
{
    $labels = $textFields + $dateFields + [
        'technical_consultation_not_required' => 'Tekniskt samråd har inte behövts',
        'start_notice_conditions' => 'Villkor i startbeskedet',
        'start_notice_conditions_details' => 'Villkor i startbesked',
        'description' => 'Beskrivning',
    ];
    echo '<dl class="project-information">';
    foreach ($labels as $field => $label) {
        $value = $project[$field] ?? '';
        if ($field === 'start_notice_conditions_details'
            && (empty($project['start_notice_conditions']) || trim((string) $value) === '')) {
            continue;
        }
        if ($field === 'technical_consultation_not_required' || $field === 'start_notice_conditions') {
            $value = $value ? 'Ja' : 'Nej';
        } elseif ($value === '') {
            $value = '–';
        }
        echo '<div><dt>' . h($label) . '</dt><dd class="preserve">' . h((string) $value) . '</dd></div>';
    }
    echo '</dl>';
}

function startNoticeConditionItems(array $project): array
{
    $conditions = explode("\n", str_replace("\r", '', (string) ($project['start_notice_conditions_details'] ?? '')));
    $conditions = array_map('trim', $conditions);
    return array_values(array_filter($conditions, static function (string $condition): bool {
        return $condition !== '';
    }));
}

function developerLabel(array $project): string
{
    $name = trim($project['developer_name'] ?? '');
    $contact = trim($project['developer_contact'] ?? '');
    if ($contact !== '' && $name !== '' && $contact !== $name) {
        return $contact . ' (' . $name . ')';
    }
    return $contact !== '' ? $contact : $name;
}

function renderParticipantInformation(array $project, array $fields): void
{
    echo '<dl class="participant-information">';
    foreach ($fields as $field => $label) {
        $value = $project[$field] ?? '';
        echo '<div><dt>' . h($label) . '</dt><dd class="preserve">' . h($value !== '' ? $value : '–') . '</dd></div>';
    }
    echo '</dl>';
}

function readAttendee($input, array $fields, string &$error): array
{
    $attendee = array_fill_keys(array_keys($fields), '');
    if (!is_array($input)) {
        $error = 'Ogiltiga deltagaruppgifter.';
        return $attendee;
    }
    foreach ($fields as $field => $label) {
        $value = $input[$field] ?? '';
        if (!is_string($value)) {
            $error = 'Ogiltiga deltagaruppgifter.';
            continue;
        }
        $value = trim($value);
        $attendee[$field] = $value;
        $length = preg_match_all('/./us', $value);
        $maxLength = $field === 'email' ? 254 : 200;
        if ($length === false || $length > $maxLength) {
            $error = $label . ' för en deltagare får innehålla högst ' . $maxLength . ' tecken.';
        } elseif ($field === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $error = 'Ange en giltig e-postadress för deltagaren.';
        }
    }
    return $attendee;
}

function hasAttendeeValues(array $attendee): bool
{
    return count(array_filter($attendee, static function (string $value): bool { return $value !== ''; })) > 0;
}

function renderAddedAttendee(string $index, array $attendee, array $fields): void
{
    echo '<div class="added-attendee"><dl class="participant-information">';
    foreach ($fields as $field => $label) {
        $value = $attendee[$field] ?? '';
        echo '<div><dt>' . h($label) . '</dt><dd class="preserve" data-attendee-field="' . h($field) . '">' . h($value !== '' ? $value : '–') . '</dd></div>';
        echo '<input type="hidden" name="attendees[' . h($index) . '][' . h($field) . ']" data-attendee-field="' . h($field) . '" value="' . h($value) . '">';
    }
    echo '</dl><button type="submit" class="text-button item-link" name="remove_attendee" value="' . h($index) . '" formnovalidate>Ta bort deltagare</button></div>';
}

function readDesignChecks($input, array $designers, bool $requireComplete, string &$error, string $category = 'projektering', string $actor = 'projektör'): array
{
    if (!is_array($input)) {
        $error = 'Ogiltiga egenkontroller för ' . $category . '.';
        return [];
    }
    $checks = [];
    foreach ($input as $index => $item) {
        if (!ctype_digit((string) $index) || !is_array($item) || !is_string($item['designer'] ?? '') || !is_string($item['company'] ?? '') || !is_string($item['status'] ?? '') || !is_string($item['deviation'] ?? '')) {
            $error = 'Ogiltiga egenkontroller för ' . $category . '.';
            continue;
        }
        $designer = $item['designer'] ?? '';
        $company = trim($item['company'] ?? '');
        $status = $item['status'] ?? '';
        $deviation = trim($item['deviation'] ?? '');
        $checks[$index] = ['designer' => $designer, 'company' => $company, 'status' => $status, 'deviation' => $deviation];
        $companyLength = preg_match_all('/./us', $company);
        $length = preg_match_all('/./us', $deviation);
        if (($designer !== '' && !in_array($designer, $designers, true)) || ($status !== '' && !in_array($status, ['ok', 'anm'], true))) {
            $error = 'Ogiltigt val för egenkontroll ' . $category . '.';
        } elseif ($requireComplete && ($designer === '' || $status === '')) {
            $error = 'Välj ' . $actor . ' och OK eller Anm för varje egenkontroll.';
        } elseif ($requireComplete && $company === '') {
            $error = 'Ange företag/namn för varje egenkontroll.';
        } elseif ($requireComplete && $status === 'anm' && $deviation === '') {
            $error = 'Beskriv avvikelsen för varje egenkontroll med Anm.';
        } elseif ($companyLength === false || $companyLength > 200) {
            $error = 'Företag/namn får innehålla högst 200 tecken.';
        } elseif ($length === false || $length > 5000) {
            $error = 'Avvikelsen får innehålla högst 5000 tecken.';
        }
    }
    return $checks;
}

function renderDesignCheck(string $index, array $check, string $type = 'design', string $actor = 'projektör'): void
{
    ?>
    <div class="condition-card design-check" data-design-check-index="<?= h($index) ?>">
        <p><strong data-design-check-display="designer"><?= h($check['designer']) ?></strong> – <span data-design-check-display="status"><?= $check['status'] === 'ok' ? 'OK' : ($check['status'] === 'anm' ? 'Anm' : 'Ej angivet') ?></span></p>
        <p class="preserve"><strong>Företag/namn:</strong> <span data-design-check-display="company"><?= h($check['company'] ?? '') ?></span></p>
        <p class="preserve" data-design-check-deviation <?= $check['status'] !== 'anm' ? 'hidden' : '' ?>><strong>Avvikelse:</strong> <span data-design-check-display="deviation"><?= h($check['deviation']) ?></span></p>
        <?php foreach (['designer', 'company', 'status', 'deviation'] as $field): ?>
            <input type="hidden" name="<?= h($type) ?>_checks[<?= h($index) ?>][<?= h($field) ?>]" data-design-check-field="<?= h($field) ?>" value="<?= h($check[$field] ?? '') ?>">
        <?php endforeach; ?>
        <button type="submit" class="text-button item-link" name="remove_<?= h($type) ?>_check" value="<?= h($index) ?>" formnovalidate>Ta bort <?= h($actor) ?></button>
    </div>
    <?php
}

if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    exit('Applikationen är inte konfigurerad. Följ instruktionerna i admin/README.md.');
}
$config = require $configPath;
if (!is_array($config) || empty($config['password_hash'])) {
    http_response_code(503);
    exit('Lösenordet är inte konfigurerat. Följ instruktionerna i admin/README.md.');
}

$error = '';
$page = $_GET['page'] ?? 'home';
if (!is_string($page)) {
    http_response_code(400);
    exit('Ogiltig sida.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf'] ?? '';
    if (!is_string($csrf) || !hash_equals($_SESSION['csrf'], $csrf)) {
        http_response_code(403);
        exit('Ogiltig förfrågan. Ladda om sidan och försök igen.');
    }

    $action = $_POST['action'] ?? '';
    if ($action === 'login') {
        $password = $_POST['password'] ?? '';
        if (is_string($password) && password_verify($password, $config['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['authenticated'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            redirect();
        }
        $error = 'Fel lösenord. Försök igen.';
    } elseif ($action === 'logout' && !empty($_SESSION['authenticated'])) {
        $_SESSION = [];
        session_destroy();
        redirect();
    }
}

$authenticated = !empty($_SESSION['authenticated']);
$pdo = null;
if ($authenticated) {
    try {
        $pdo = new PDO(
            'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
            $config['db_user'],
            $config['db_password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
    } catch (PDOException $exception) {
        error_log('Databasanslutning misslyckades: ' . $exception->getMessage());
        http_response_code(503);
        exit('Det gick inte att ansluta till databasen. Kontrollera konfigurationen och försök igen.');
    }
}

$projectTextFields = [
    'name' => 'Projektnamn',
    'case_number' => 'Ärendenummer',
    'property' => 'Fastighet',
    'municipality' => 'Kommun',
    'address' => 'Adress',
    'developer_name' => 'Byggherre – namn/företag',
    'developer_contact' => 'Byggherre – kontaktperson',
    'developer_email' => 'Byggherre – e-post',
    'inspector_name' => 'Kontrollansvarig – namn',
    'inspector_company' => 'Kontrollansvarig – företag',
    'inspector_email' => 'Kontrollansvarig – e-post',
];
$projectDateFields = [
    'building_permit_date' => 'Datum för bygglov',
    'technical_consultation_date' => 'Datum för tekniskt samråd',
    'start_notice_date' => 'Datum för startbesked',
];
$inspectorFields = [
    'inspector_name' => 'Namn',
    'inspector_company' => 'Företag',
    'inspector_email' => 'E-post',
];
$developerFields = [
    'developer_name' => 'Namn/företag',
    'developer_contact' => 'Kontaktperson',
    'developer_email' => 'E-post',
];
$attendeeFields = ['role' => 'Roll', 'name' => 'Namn', 'company' => 'Företag', 'email' => 'E-post'];
$emptyAttendee = array_fill_keys(array_keys($attendeeFields), '');
$temperatureOptions = [];
foreach (range(-20, 40) as $temperature) {
    $temperatureOptions[(string) $temperature] = $temperature . ' °C';
}
$weatherFields = [
    'temperature' => ['label' => 'Temperatur', 'options' => $temperatureOptions],
    'wind' => ['label' => 'Vind', 'options' => [
        'calm' => 'Vindstilla',
        'light' => 'Svag vind',
        'moderate' => 'Måttlig vind',
        'strong' => 'Hård vind',
    ]],
    'cloudiness' => ['label' => 'Molnighet', 'options' => [
        'clear' => 'Inga moln',
        'few' => 'Enstaka moln',
        'scattered' => 'Spridda moln',
        'overcast' => 'Mulet',
    ]],
    'precipitation' => ['label' => 'Nederbörd', 'options' => [
        'none' => 'Ingen',
        'light_rain' => 'Svagt regn',
        'heavy_rain' => 'Kraftigt regn',
        'snow' => 'Snö',
    ]],
];
$weather = array_fill_keys(array_keys($weatherFields), '');
$projectDetails = array_fill_keys(array_keys($projectTextFields + $projectDateFields), '');
$projectDetails['description'] = '';
$projectDetails['technical_consultation_not_required'] = false;
$projectDetails['start_notice_conditions'] = false;
$projectDetails['start_notice_conditions_details'] = '';
$visitDate = date('Y-m-d');
$visitNotes = '';
$visitAttendees = [];
$pendingAttendee = $emptyAttendee;
$legacyAttendees = '';
$startNoticeConditionResults = [];
$workEnvironmentPlanStatus = '';
$workEnvironmentPlanDate = '';
$workEnvironmentComment = '';
$controlPlanDate = '';
$controlPlanSigningStatus = '';
$controlPlanRemark = '';
$workEnvironmentFields = [
    'bas_p_name' => 'BAS-P',
    'bas_p_handler' => 'Handläggare för BAS-P',
    'bas_u_name' => 'BAS-U',
    'bas_u_handler' => 'Handläggare för BAS-U',
];
$workEnvironmentValues = array_fill_keys(array_keys($workEnvironmentFields), '');
$designers = ['Arkitekt', 'Konstruktör', 'Mark', 'EL', 'VS', 'Vent', 'Styr', 'TiL', 'Brand'];
$designChecks = [];
$pendingDesignCheck = ['designer' => '', 'company' => '', 'status' => '', 'deviation' => ''];
$contractors = ['Bygg', 'Mark', 'EL', 'VS', 'Vent', 'Styr', 'Måleri', 'Golv', 'Lås'];
$productionChecks = [];
$pendingProductionCheck = ['designer' => '', 'company' => '', 'status' => '', 'deviation' => ''];
$checkGroups = [
    'design' => ['category' => 'projektering', 'actor' => 'projektör', 'options' => $designers, 'checks' => &$designChecks, 'pending' => &$pendingDesignCheck],
    'production' => ['category' => 'produktion', 'actor' => 'entreprenör', 'options' => $contractors, 'checks' => &$productionChecks, 'pending' => &$pendingProductionCheck],
];
$developerAbsent = [];
$selectedProject = is_string($_GET['project_id'] ?? null) ? $_GET['project_id'] : '';
$editId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save_project') {
        $page = 'projects';
        foreach ($projectTextFields + $projectDateFields + ['description' => 'Beskrivning'] as $field => $label) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value)) {
                $error = 'Ogiltigt värde för ' . $label . '.';
                continue;
            }
            $projectDetails[$field] = trim($value);
        }
        $projectDetails['technical_consultation_not_required'] = isset($_POST['technical_consultation_not_required']);
        $projectDetails['start_notice_conditions'] = isset($_POST['start_notice_conditions']);
        $conditionsDetails = $_POST['start_notice_conditions_details'] ?? '';
        if (!is_string($conditionsDetails)) {
            $error = 'Ogiltiga villkor i startbeskedet.';
        } else {
            $projectDetails['start_notice_conditions_details'] = $projectDetails['start_notice_conditions'] ? trim($conditionsDetails) : '';
            if (strlen($projectDetails['start_notice_conditions_details']) > 65535) {
                $error = 'Villkoren i startbeskedet är för långa.';
            }
        }
        if ($projectDetails['technical_consultation_not_required']) {
            $projectDetails['technical_consultation_date'] = '';
        }
        $rawId = $_POST['id'] ?? '';
        $editId = $rawId === '' ? null : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($editId === false || $projectDetails['name'] === '') {
            $error = 'Ange ett projektnamn och välj ett giltigt projekt.';
        }
        foreach ($projectTextFields as $field => $label) {
            $length = preg_match_all('/./us', $projectDetails[$field]);
            $maxLength = in_array($field, ['developer_email', 'inspector_email'], true) ? 254 : 200;
            if ($length === false || $length > $maxLength) {
                $error = $label . ' får innehålla högst ' . $maxLength . ' tecken.';
            } elseif ($maxLength === 254 && $projectDetails[$field] !== '' && !filter_var($projectDetails[$field], FILTER_VALIDATE_EMAIL)) {
                $error = 'Ange en giltig e-postadress för ' . $label . '.';
            }
        }
        foreach ($projectDateFields as $field => $label) {
            $value = $projectDetails[$field];
            if ($value !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
                || (int) $parts[1] < 1000 || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
                $error = 'Ange ett giltigt datum för ' . $label . '.';
            }
        }
        if ($error === '') {
            $values = $projectDetails;
            foreach ($projectDateFields as $field => $label) {
                $values[$field] = $values[$field] === '' ? null : $values[$field];
            }
            $values['technical_consultation_not_required'] = (int) $values['technical_consultation_not_required'];
            $values['start_notice_conditions'] = (int) $values['start_notice_conditions'];
            $columns = array_keys($values);
            if ($editId) {
                $statement = $pdo->prepare('SELECT id FROM projects WHERE id = ?');
                $statement->execute([$editId]);
                if (!$statement->fetch()) {
                    $error = 'Projektet finns inte.';
                } else {
                    $assignments = array_map(static function (string $column): string { return $column . ' = ?'; }, $columns);
                    $statement = $pdo->prepare('UPDATE projects SET ' . implode(', ', $assignments) . ' WHERE id = ?');
                    $statement->execute([...array_values($values), $editId]);
                }
            } else {
                $statement = $pdo->prepare('INSERT INTO projects (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');
                $statement->execute(array_values($values));
            }
            if ($error === '') {
                redirect('page=projects&saved=1');
            }
        }
    } elseif ($action === 'save_visit') {
        $page = 'visits';
        $selectedProject = is_string($_POST['project_id'] ?? null) ? $_POST['project_id'] : '';
        $visitDate = is_string($_POST['visit_date'] ?? null) ? $_POST['visit_date'] : '';
        $visitNotes = is_string($_POST['notes'] ?? null) ? trim($_POST['notes']) : '';
        $workEnvironmentPlanStatus = is_string($_POST['work_environment_plan_status'] ?? null) ? $_POST['work_environment_plan_status'] : '';
        $workEnvironmentPlanDate = is_string($_POST['work_environment_plan_date'] ?? null) ? $_POST['work_environment_plan_date'] : '';
        $controlPlanDate = is_string($_POST['control_plan_date'] ?? null) ? $_POST['control_plan_date'] : '';
        $controlPlanSigningStatus = is_string($_POST['control_plan_signing_status'] ?? null) ? $_POST['control_plan_signing_status'] : '';
        $controlPlanRemarkInput = $_POST['control_plan_remark'] ?? '';
        $controlPlanRemark = is_string($controlPlanRemarkInput) ? trim($controlPlanRemarkInput) : '';
        if ($workEnvironmentPlanStatus === 'missing') {
            $workEnvironmentPlanDate = '';
        }
        $workEnvironmentError = '';
        foreach ($workEnvironmentFields as $field => $label) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value)) {
                $workEnvironmentError = 'Ogiltigt värde för ' . $label . '.';
                continue;
            }
            $workEnvironmentValues[$field] = trim($value);
            $length = preg_match_all('/./us', $workEnvironmentValues[$field]);
            if ($length === false || $length > 200) {
                $workEnvironmentError = $label . ' får innehålla högst 200 tecken.';
            }
        }
        $workEnvironmentCommentInput = $_POST['work_environment_comment'] ?? '';
        if (!is_string($workEnvironmentCommentInput)) {
            $workEnvironmentError = 'Ogiltig kommentar om arbetsmiljö.';
        } else {
            $workEnvironmentComment = trim($workEnvironmentCommentInput);
            $length = preg_match_all('/./us', $workEnvironmentComment);
            if ($length === false || $length > 5000) {
                $workEnvironmentError = 'Kommentaren om arbetsmiljö får innehålla högst 5000 tecken.';
            }
        }
        $designChecksError = '';
        foreach ($checkGroups as $type => &$group) {
            $group['checks'] = readDesignChecks($_POST[$type . '_checks'] ?? [], $group['options'], false, $designChecksError, $group['category'], $group['actor']);
            $pendingChecks = readDesignChecks([$_POST['pending_' . $type . '_check'] ?? $group['pending']], $group['options'], false, $designChecksError, $group['category'], $group['actor']);
            if ($pendingChecks) {
                $group['pending'] = $pendingChecks[0];
            }
        }
        unset($group);
        $conditionResultsInput = $_POST['start_notice_condition_results'] ?? [];
        if (is_array($conditionResultsInput)) {
            foreach ($conditionResultsInput as $index => $conditionResult) {
                if (!is_array($conditionResult)) {
                    continue;
                }
                $status = $conditionResult['status'] ?? '';
                $comment = $conditionResult['comment'] ?? '';
                $startNoticeConditionResults[$index] = [
                    'status' => is_string($status) && in_array($status, ['ok', 'not_ok'], true) ? $status : '',
                    'comment' => is_string($comment) ? $comment : '',
                ];
            }
        }
        $attendeesInput = $_POST['attendees'] ?? [];
        $attendeesError = '';
        $legacyAttendeesInput = $_POST['additional_attendees'] ?? '';
        if (!is_string($legacyAttendeesInput)) {
            $attendeesError = 'Ogiltiga deltagaruppgifter.';
        } else {
            $legacyAttendees = trim($legacyAttendeesInput);
            if (strlen($legacyAttendees) > 65535) {
                $attendeesError = 'Deltagartexten är för lång.';
            }
        }
        $removeIndex = $_POST['remove_attendee'] ?? null;
        if ($removeIndex !== null && (!is_string($removeIndex) || !ctype_digit($removeIndex))) {
            $attendeesError = 'Ogiltig deltagare.';
            $removeIndex = null;
        }
        $removed = false;
        if (!is_array($attendeesInput)) {
            $attendeesError = 'Ogiltiga deltagaruppgifter.';
        } else {
            foreach ($attendeesInput as $index => $attendeeInput) {
                if ($removeIndex !== null && (string) $index === $removeIndex) {
                    $removed = true;
                    continue;
                }
                $attendee = readAttendee($attendeeInput, $attendeeFields, $attendeesError);
                if (hasAttendeeValues($attendee)) {
                    $visitAttendees[] = $attendee;
                }
            }
        }
        if ($removeIndex !== null && !$removed) {
            $attendeesError = 'Deltagaren finns inte.';
        }
        $pendingAttendee = readAttendee($_POST['pending_attendee'] ?? [], $attendeeFields, $attendeesError);
        $developerAbsent = is_array($_POST['developer_absent'] ?? null) ? $_POST['developer_absent'] : [];
        $weatherValid = true;
        foreach ($weatherFields as $field => $definition) {
            $value = $_POST[$field] ?? '';
            if (!is_string($value) || $value !== '' && !array_key_exists($value, $definition['options'])) {
                $weatherValid = false;
            } else {
                $weather[$field] = $value;
            }
        }
        $projectId = filter_var($selectedProject, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $date = DateTime::createFromFormat('!Y-m-d', $visitDate);
        $checkAction = null;
        foreach ($checkGroups as $type => $group) {
            if (isset($_POST['add_' . $type . '_check']) || isset($_POST['remove_' . $type . '_check'])) {
                $checkAction = $type;
                break;
            }
        }
        if ($checkAction !== null) {
            $error = $attendeesError !== '' ? $attendeesError : ($workEnvironmentError !== '' ? $workEnvironmentError : ($designChecksError !== '' ? $designChecksError : (!$weatherValid ? 'Välj giltiga klimatförhållanden.' : '')));
            $group = &$checkGroups[$checkAction];
            if (isset($_POST['add_' . $checkAction . '_check']) && $error === '') {
                $pendingChecks = readDesignChecks([$group['pending']], $group['options'], true, $error, $group['category'], $group['actor']);
                if ($error === '') {
                    if ($pendingChecks[0]['status'] === 'ok') {
                        $pendingChecks[0]['deviation'] = '';
                    }
                    $group['checks'][] = $pendingChecks[0];
                    $group['pending'] = ['designer' => '', 'company' => '', 'status' => '', 'deviation' => ''];
                }
            } elseif (isset($_POST['remove_' . $checkAction . '_check'])) {
                $removeCheck = $_POST['remove_' . $checkAction . '_check'];
                if (!is_string($removeCheck) || !ctype_digit($removeCheck) || !array_key_exists((int) $removeCheck, $group['checks'])) {
                    $error = 'Egenkontrollen finns inte.';
                } else {
                    unset($group['checks'][(int) $removeCheck]);
                    $group['checks'] = array_values($group['checks']);
                }
            }
            unset($group);
        } elseif (isset($_POST['add_attendee'])) {
            $error = $attendeesError !== '' ? $attendeesError : ($workEnvironmentError !== '' ? $workEnvironmentError : ($designChecksError !== '' ? $designChecksError : (!$weatherValid ? 'Välj giltiga klimatförhållanden.' : '')));
            if ($error === '' && !hasAttendeeValues($pendingAttendee)) {
                $error = 'Fyll i minst ett deltagarfält innan du lägger till deltagaren.';
            } elseif ($error === '') {
                $visitAttendees[] = $pendingAttendee;
                $pendingAttendee = $emptyAttendee;
            }
        } elseif (isset($_POST['remove_attendee'])) {
            $error = $attendeesError !== '' ? $attendeesError : ($workEnvironmentError !== '' ? $workEnvironmentError : ($designChecksError !== '' ? $designChecksError : (!$weatherValid ? 'Välj giltiga klimatförhållanden.' : '')));
        } elseif (!$projectId || !$date || $date->format('Y-m-d') !== $visitDate || $visitDate < '1000-01-01') {
            $error = 'Välj ett projekt och ange ett giltigt datum.';
        } elseif ($attendeesError !== '') {
            $error = $attendeesError;
        } elseif (hasAttendeeValues($pendingAttendee)) {
            $error = 'Klicka på Lägg till deltagare innan du sparar protokollet.';
        } elseif (!$weatherValid) {
            $error = 'Välj giltiga klimatförhållanden.';
        } elseif ($workEnvironmentError !== '') {
            $error = $workEnvironmentError;
        } elseif ($designChecksError !== '') {
            $error = $designChecksError;
        } elseif ($pendingDesignCheck['designer'] !== '' || $pendingDesignCheck['company'] !== '' || $pendingDesignCheck['status'] !== '' || $pendingDesignCheck['deviation'] !== '') {
            $error = 'Lägg till projektören eller rensa valet innan du sparar protokollet.';
        } elseif ($pendingProductionCheck['designer'] !== '' || $pendingProductionCheck['company'] !== '' || $pendingProductionCheck['status'] !== '' || $pendingProductionCheck['deviation'] !== '') {
            $error = 'Lägg till entreprenören eller rensa valet innan du sparar protokollet.';
        } elseif (!in_array($workEnvironmentPlanStatus, ['yes', 'missing'], true)) {
            $error = 'Ange status för arbetsmiljöplanen.';
        } elseif ($workEnvironmentPlanStatus === 'yes' && (
            !($workEnvironmentPlanDateObject = DateTime::createFromFormat('!Y-m-d', $workEnvironmentPlanDate))
            || $workEnvironmentPlanDateObject->format('Y-m-d') !== $workEnvironmentPlanDate
            || $workEnvironmentPlanDate < '1000-01-01'
        )) {
            $error = 'Ange ett giltigt datum för arbetsmiljöplanen.';
        } elseif (
            !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $controlPlanDate)
            || !($controlPlanDateObject = DateTime::createFromFormat('!Y-m-d', $controlPlanDate))
            || $controlPlanDateObject->format('Y-m-d') !== $controlPlanDate
            || $controlPlanDate < '1000-01-01'
        ) {
            $error = 'Ange ett giltigt datum för kontrollplan PBL.';
        } elseif (!in_array($controlPlanSigningStatus, ['yes', 'no'], true)) {
            $error = 'Ange om signeringen av kontrollplanen är i fas med projektet.';
        } elseif ($controlPlanSigningStatus === 'no' && !is_string($controlPlanRemarkInput)) {
            $error = 'Ogiltig anmärkning för kontrollplan PBL.';
        } elseif ($controlPlanSigningStatus === 'no' && !preg_match('/[^\s\p{Z}\x{FEFF}]/u', $controlPlanRemark)) {
            $error = 'Ange en anmärkning när signeringen inte är i fas med projektet.';
        } elseif ($controlPlanSigningStatus === 'no' && (
            ($controlPlanRemarkLength = preg_match_all('/./us', $controlPlanRemark)) === false
            || $controlPlanRemarkLength > 5000
        )) {
            $error = 'Anmärkningen för kontrollplan PBL får innehålla högst 5000 tecken.';
        } elseif (isset($_POST['save_and_print']) && !is_file(__DIR__ . '/vendor/autoload.php')) {
            $error = 'PDF-funktionen är inte installerad. Kör Composer enligt installationsanvisningarna.';
        } else {
            foreach ($checkGroups as $type => &$group) {
                $group['checks'] = readDesignChecks($_POST[$type . '_checks'] ?? [], $group['options'], true, $designChecksError, $group['category'], $group['actor']);
            }
            unset($group);
            if ($designChecksError !== '') {
                $error = $designChecksError;
            }
        }
        if ($error === '' && $checkAction === null
            && !isset($_POST['add_attendee']) && !isset($_POST['remove_attendee'])) {
            $statement = $pdo->prepare('SELECT * FROM projects WHERE id = ?');
            $statement->execute([$projectId]);
            $visitProject = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$visitProject) {
                $error = 'Projektet finns inte.';
            } elseif (trim($visitProject['inspector_name']) === '') {
                $error = 'Ange kontrollansvarigs namn i projektet innan du sparar ett platsbesök.';
            } else {
                $conditionItems = !empty($visitProject['start_notice_conditions']) ? startNoticeConditionItems($visitProject) : [];
                $conditionResults = [];
                if ($conditionItems && !is_array($conditionResultsInput)) {
                    $error = 'Ogiltiga statusuppgifter för villkor i startbesked.';
                } else {
                    foreach ($conditionItems as $index => $condition) {
                        $conditionResult = $conditionResultsInput[$index] ?? [];
                        $status = is_array($conditionResult) ? ($conditionResult['status'] ?? '') : '';
                        $comment = is_array($conditionResult) ? ($conditionResult['comment'] ?? '') : '';
                        if (!is_string($status) || !in_array($status, ['ok', 'not_ok'], true)) {
                            $error = 'Välj OK eller EJ OK för varje villkor i startbeskedet.';
                            break;
                        }
                        if (!is_string($comment)) {
                            $error = 'Ogiltig notering för villkor i startbesked.';
                            break;
                        }
                        $comment = trim($comment);
                        $commentLength = preg_match_all('/./us', $comment);
                        if ($commentLength === false || $commentLength > 5000) {
                            $error = 'Noteringen för ett villkor får innehålla högst 5000 tecken.';
                            break;
                        }
                        $conditionResults[] = [
                            'condition' => $condition,
                            'status' => $status,
                            'comment' => $comment,
                        ];
                    }
                }
                if ($error === '') {
                    $snapshot = array_intersect_key($visitProject, $projectDetails);
                    $snapshot['developer_attending'] = developerLabel($visitProject) === '' ? null : !isset($developerAbsent[$projectId]);
                    $statement = $pdo->prepare('INSERT INTO site_visits (project_id, visit_date, notes, project_snapshot, additional_attendees, structured_attendees, temperature, wind, cloudiness, precipitation, start_notice_condition_results, work_environment_plan_status, work_environment_plan_date, bas_p_name, bas_p_handler, bas_u_name, bas_u_handler, work_environment_comment, design_checks, production_checks, control_plan_date, control_plan_signing_status, control_plan_remark) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $weatherValues = array_map(static function (string $value) { return $value === '' ? null : $value; }, array_values($weather));
                    $conditionResultsJson = $conditionResults ? json_encode($conditionResults, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
                    $planDateValue = $workEnvironmentPlanStatus === 'yes' ? $workEnvironmentPlanDate : null;
                    foreach ($checkGroups as &$group) {
                        foreach ($group['checks'] as &$check) {
                            if ($check['status'] === 'ok') {
                                $check['deviation'] = '';
                            }
                        }
                        unset($check);
                    }
                    unset($group);
                    $designChecksJson = $designChecks ? json_encode(array_values($designChecks), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
                    $productionChecksJson = $productionChecks ? json_encode(array_values($productionChecks), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null;
                    $statement->execute([$projectId, $visitDate, $visitNotes, json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $legacyAttendees, json_encode($visitAttendees, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ...$weatherValues, $conditionResultsJson, $workEnvironmentPlanStatus, $planDateValue, ...array_values($workEnvironmentValues), $workEnvironmentComment, $designChecksJson, $productionChecksJson, $controlPlanDate, $controlPlanSigningStatus, $controlPlanSigningStatus === 'no' ? $controlPlanRemark : null]);
                    if (isset($_POST['save_and_print'])) {
                        redirect('page=visit&id=' . $pdo->lastInsertId() . '&format=pdf');
                    }
                    redirect('page=visits&project_id=' . $projectId . '&saved=1');
                }
            }
        }
    } elseif ($action !== 'login' && $action !== 'logout') {
        http_response_code(400);
        exit('Ogiltig åtgärd.');
    }
}

$projects = [];
$visitsByProject = [];
if ($authenticated && ($page === 'projects' || $page === 'visits')) {
    $projects = $pdo->query('SELECT * FROM projects ORDER BY name, id')->fetchAll(PDO::FETCH_ASSOC);
    if ($page === 'projects' && $editId && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $statement = $pdo->prepare('SELECT * FROM projects WHERE id = ?');
        $statement->execute([$editId]);
        $project = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$project) {
            http_response_code(404);
            exit('Projektet finns inte.');
        }
        foreach ($projectDetails as $field => $value) {
            $projectDetails[$field] = $project[$field] ?? '';
        }
    }
    if ($page === 'visits') {
        $visits = $pdo->query(
            'SELECT id, project_id, visit_date
             FROM site_visits ORDER BY id ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($visits as $visit) {
            $projectId = $visit['project_id'];
            if (!isset($visitsByProject[$projectId])) {
                $visitsByProject[$projectId] = [];
            }
            $visit['number'] = count($visitsByProject[$projectId]) + 1;
            $visitsByProject[$projectId][] = $visit;
        }
        foreach ($visitsByProject as &$projectVisits) {
            usort($projectVisits, static function (array $a, array $b): int {
                return strcmp($a['visit_date'], $b['visit_date']) ?: ($a['id'] <=> $b['id']);
            });
        }
        unset($projectVisits);
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && $selectedProject !== '') {
            foreach ($projects as $project) {
                if ((string) $project['id'] !== $selectedProject) {
                    continue;
                }

                $statement = $pdo->prepare('SELECT * FROM site_visits WHERE project_id = ? ORDER BY id DESC LIMIT 1');
                $statement->execute([$project['id']]);
                $latestVisit = $statement->fetch(PDO::FETCH_ASSOC);
                if ($latestVisit) {
                    $decodeVisitList = static function (?string $json): array {
                        if ($json === null || $json === '') {
                            return [];
                        }
                        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                        if (!is_array($decoded)) {
                            throw new UnexpectedValueException('Ogiltiga sparade protokolluppgifter.');
                        }
                        return $decoded;
                    };

                    $visitNotes = $latestVisit['notes'];
                    $legacyAttendees = $latestVisit['additional_attendees'] ?? '';
                    $visitAttendees = $decodeVisitList($latestVisit['structured_attendees'] ?? null);
                    foreach (array_keys($weather) as $field) {
                        $weather[$field] = $latestVisit[$field] === null ? '' : (string) $latestVisit[$field];
                    }
                    $savedConditionResults = $decodeVisitList($latestVisit['start_notice_condition_results'] ?? null);
                    $currentConditions = startNoticeConditionItems($project);
                    $matchedConditionIndexes = [];
                    foreach ($savedConditionResults as $conditionResult) {
                        if (!is_array($conditionResult) || !is_string($conditionResult['condition'] ?? null)) {
                            continue;
                        }
                        foreach ($currentConditions as $conditionIndex => $condition) {
                            if ($condition === $conditionResult['condition'] && !isset($matchedConditionIndexes[$conditionIndex])) {
                                $startNoticeConditionResults[$conditionIndex] = [
                                    'status' => $conditionResult['status'] ?? '',
                                    'comment' => $conditionResult['comment'] ?? '',
                                ];
                                $matchedConditionIndexes[$conditionIndex] = true;
                                break;
                            }
                        }
                    }
                    $workEnvironmentPlanStatus = $latestVisit['work_environment_plan_status'] ?? '';
                    $workEnvironmentPlanDate = $latestVisit['work_environment_plan_date'] ?? '';
                    foreach (array_keys($workEnvironmentValues) as $field) {
                        $workEnvironmentValues[$field] = $latestVisit[$field] ?? '';
                    }
                    $workEnvironmentComment = $latestVisit['work_environment_comment'] ?? '';
                    $controlPlanDate = $latestVisit['control_plan_date'] ?? '';
                    $controlPlanSigningStatus = $latestVisit['control_plan_signing_status'] ?? '';
                    $controlPlanRemark = $latestVisit['control_plan_remark'] ?? '';
                    $designChecks = $decodeVisitList($latestVisit['design_checks'] ?? null);
                    $productionChecks = $decodeVisitList($latestVisit['production_checks'] ?? null);
                    $snapshot = $decodeVisitList($latestVisit['project_snapshot'] ?? null);
                    if (($snapshot['developer_attending'] ?? null) === false) {
                        $developerAbsent[$project['id']] = true;
                    }
                }
                break;
            }
        }
    }
} elseif ($authenticated && $page === 'visit') {
    $visitId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$visitId) {
        http_response_code(404);
        exit('Platsbesöket finns inte.');
    }
    $statement = $pdo->prepare(
        'SELECT site_visits.*, projects.name AS project_name,
            projects.property AS project_property,
            projects.municipality AS project_municipality,
            projects.developer_name AS project_developer_name,
            projects.developer_contact AS project_developer_contact,
            projects.description AS project_description,
            (SELECT COUNT(*) FROM site_visits AS earlier
             WHERE earlier.project_id = site_visits.project_id AND earlier.id <= site_visits.id) AS number
         FROM site_visits JOIN projects ON projects.id = site_visits.project_id
         WHERE site_visits.id = ?'
    );
    $statement->execute([$visitId]);
    $visit = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$visit) {
        http_response_code(404);
        exit('Platsbesöket finns inte.');
    }
    $snapshot = $visit['project_snapshot'] !== null ? json_decode($visit['project_snapshot'], true, 512, JSON_THROW_ON_ERROR) : null;
    $savedStartNoticeConditionResults = $visit['start_notice_condition_results'] !== null ? json_decode($visit['start_notice_condition_results'], true, 512, JSON_THROW_ON_ERROR) : [];
    $savedDesignChecks = $visit['design_checks'] !== null ? json_decode($visit['design_checks'], true, 512, JSON_THROW_ON_ERROR) : [];
    $savedProductionChecks = $visit['production_checks'] !== null ? json_decode($visit['production_checks'], true, 512, JSON_THROW_ON_ERROR) : [];
} elseif ($authenticated && $page !== 'home') {
    http_response_code(404);
    exit('Sidan finns inte.');
}
$pdfRequested = $authenticated && $page === 'visit' && ($_GET['format'] ?? '') === 'pdf';
if ($pdfRequested) {
    if (!is_file(__DIR__ . '/vendor/autoload.php')) {
        http_response_code(503);
        exit('PDF-funktionen är inte installerad. Kör Composer enligt installationsanvisningarna.');
    }
    ob_start();
}
?>
<!doctype html>
<html lang="sv">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= !$authenticated ? 'Logga in' : ($page === 'projects' ? 'Projekt' : (in_array($page, ['visit', 'visits'], true) ? 'Platsbesök' : 'Översikt')) ?> | HRC Byggprojekt</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="index.php"><span class="brand-mark">H</span><span>HRC <strong>Byggprojekt</strong><small>PROJEKTVERKTYG</small></span></a>
        <?php if ($authenticated): ?>
            <form method="post" class="logout">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="logout">
                <button class="text-button" type="submit">Logga ut <span aria-hidden="true">↗</span></button>
            </form>
        <?php endif; ?>
    </div>
</header>
<main class="container">
    <?php if (!$authenticated): ?>
        <section class="login-card">
            <span class="eyebrow">VÄLKOMMEN</span>
            <h1>Logga in</h1>
            <p class="lead">Ange lösenordet för att komma åt dina projekt och platsbesök.</p>
            <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= h($error) ?></div><?php endif; ?>
            <form method="post" class="form">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="login">
                <label for="password">Lösenord</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required autofocus>
                <button class="button" type="submit">Logga in <span aria-hidden="true">→</span></button>
            </form>
        </section>
    <?php elseif ($page === 'home'): ?>
        <section class="intro">
            <span class="eyebrow">DIN ARBETSPLATS</span>
            <h1>Allt börjar med<br><em>ett bra bygge.</em></h1>
            <p class="lead">Samla dina projekt och dokumentera det som händer på plats.</p>
        </section>
        <div class="section-heading"><h2>Vad vill du göra?</h2><span>VÄLJ ETT ALTERNATIV</span></div>
        <div class="dashboard">
            <a class="choice" href="?page=projects">
                <span class="choice-number">01 / PROJEKT</span>
                <span class="choice-icon" aria-hidden="true">▦</span>
                <h3>Skapa eller redigera projekt</h3>
                <p>Håll ordning på dina projekt och deras information.</p>
                <span class="choice-link">Hantera projekt <span aria-hidden="true">→</span></span>
            </a>
            <a class="choice" href="?page=visits">
                <span class="choice-number">02 / PLATSBESÖK</span>
                <span class="choice-icon" aria-hidden="true">▤</span>
                <h3>Skriv eller visa platsbesöksprotokoll</h3>
                <p>Dokumentera besök och hitta tidigare anteckningar.</p>
                <span class="choice-link">Visa platsbesök <span aria-hidden="true">→</span></span>
            </a>
            <form class="choice choice-logout" method="post">
                <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="logout">
                <span class="choice-number">03 / KONTO</span>
                <span class="choice-icon" aria-hidden="true">↗</span>
                <h3>Logga ut</h3>
                <p>Avsluta din session på den här enheten.</p>
                <button class="choice-link text-button" type="submit">Logga ut <span aria-hidden="true">→</span></button>
            </form>
        </div>
    <?php elseif ($page === 'visit'): ?>
        <a class="back" href="?page=visits&amp;project_id=<?= h((string) $visit['project_id']) ?>">← Till platsbesöken</a>
        <?php if ($pdfRequested) { ob_start(); } ?>
        <?php if ($pdfRequested): ?>
            <?php
            $headerProject = is_array($snapshot) ? $snapshot : [];
            $headerValue = static function (string $field, string $fallback) use ($headerProject): string {
                return array_key_exists($field, $headerProject) ? (string) $headerProject[$field] : $fallback;
            };
            $headerDeveloper = developerLabel([
                'developer_name' => $headerValue('developer_name', (string) $visit['project_developer_name']),
                'developer_contact' => $headerValue('developer_contact', (string) $visit['project_developer_contact']),
            ]);
            $logoContents = file_get_contents(__DIR__ . '/images/logga_ny.png');
            if ($logoContents === false) {
                throw new RuntimeException('PDF-logotypen kunde inte läsas.');
            }
            $pdfLogoData = 'data:image/png;base64,' . base64_encode($logoContents);
            ?>
            <section class="pdf-project-header">
                <div class="pdf-brand">
                    <img class="pdf-logo" src="<?= h($pdfLogoData) ?>" alt="HRC Byggprojekt">
                </div>
                <div class="pdf-project-details">
                    <h2>Arbetsplatsbesök <?= h((string) $visit['number']) ?> / PROTOKOLL</h2>
                    <dl>
                        <div><dt>Datum</dt><dd><?= h($visit['visit_date']) ?></dd></div>
                        <div><dt>Fastighet</dt><dd><?= h($headerValue('property', (string) $visit['project_property']) ?: '–') ?></dd></div>
                        <div><dt>Kommun</dt><dd><?= h($headerValue('municipality', (string) $visit['project_municipality']) ?: '–') ?></dd></div>
                        <div><dt>Byggherre</dt><dd><?= h($headerDeveloper !== '' ? $headerDeveloper : '–') ?></dd></div>
                        <div class="pdf-project-description"><dt>Beskrivning</dt><dd><?= h($headerValue('description', (string) $visit['project_description']) ?: '–') ?></dd></div>
                    </dl>
                </div>
            </section>
        <?php endif; ?>
        <div class="page-heading<?= $pdfRequested ? ' pdf-page-heading' : '' ?>">
            <span class="eyebrow">PLATSBESÖKSPROTOKOLL</span>
            <h1>Platsbesök <?= h((string) $visit['number']) ?></h1>
            <p class="lead"><?= h($snapshot['name'] ?? $visit['project_name']) ?> · <?= h($visit['visit_date']) ?></p>
            <?php if (!$pdfRequested): ?>
                <a class="button protocol-pdf" href="?page=visit&amp;id=<?= h((string) $visitId) ?>&amp;format=pdf" target="_blank" rel="noopener">Visa PDF för utskrift <span aria-hidden="true">↗</span></a>
            <?php endif; ?>
        </div>
        <section class="panel protocol">
            <?php if ($snapshot !== null): ?>
                <div class="protocol-section">
                    <h2>Projektuppgifter</h2>
                    <?php renderProjectInformation($snapshot, $projectTextFields, $projectDateFields); ?>
                </div>
            <?php else: ?>
                <p class="form-hint">Projektuppgifter och deltagare sparades inte i äldre protokoll.</p>
            <?php endif; ?>
            <?php $savedAttendees = $visit['structured_attendees'] !== null ? json_decode($visit['structured_attendees'], true, 512, JSON_THROW_ON_ERROR) : []; ?>
            <?php if ($pdfRequested): ?>
                <div class="protocol-section protocol-section--attendees">
                    <h2>Närvarande</h2>
                    <table class="pdf-data-table pdf-participants-table">
                        <thead>
                            <tr><th>Roll</th><th>Namn</th><th>Företag</th><th>E-post</th></tr>
                        </thead>
                        <tbody>
                            <?php if ($snapshot !== null): ?>
                                <tr>
                                    <td>Kontrollansvarig</td>
                                    <td><?= h(trim((string) ($snapshot['inspector_name'] ?? '')) ?: '–') ?></td>
                                    <td><?= h(trim((string) ($snapshot['inspector_company'] ?? '')) ?: '–') ?></td>
                                    <td><?= h(trim((string) ($snapshot['inspector_email'] ?? '')) ?: '–') ?></td>
                                </tr>
                                <?php if (($snapshot['developer_attending'] ?? null) !== false): ?>
                                    <?php
                                    $developerName = trim((string) ($snapshot['developer_name'] ?? ''));
                                    $developerContact = trim((string) ($snapshot['developer_contact'] ?? ''));
                                    $developerPerson = $developerContact !== '' ? $developerContact : $developerName;
                                    $developerCompany = $developerContact !== '' && $developerName !== $developerContact ? $developerName : '';
                                    ?>
                                    <tr>
                                        <td>Byggherre</td>
                                        <td><?= h($developerPerson !== '' ? $developerPerson : '–') ?></td>
                                        <td><?= h($developerCompany !== '' ? $developerCompany : '–') ?></td>
                                        <td><?= h(trim((string) ($snapshot['developer_email'] ?? '')) ?: '–') ?></td>
                                    </tr>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php foreach ($savedAttendees as $attendee): ?>
                                <tr>
                                    <td><?= h(trim((string) ($attendee['role'] ?? '')) ?: '–') ?></td>
                                    <td><?= h(trim((string) ($attendee['name'] ?? '')) ?: '–') ?></td>
                                    <td><?= h(trim((string) ($attendee['company'] ?? '')) ?: '–') ?></td>
                                    <td><?= h(trim((string) ($attendee['email'] ?? '')) ?: '–') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($visit['additional_attendees'] !== null && $visit['additional_attendees'] !== ''): ?>
                                <tr>
                                    <td>Övriga deltagare</td>
                                    <td colspan="3" class="preserve"><?= h($visit['additional_attendees']) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <?php if ($snapshot !== null): ?>
                    <div class="protocol-section">
                        <h2>Deltagare</h2>
                        <h3>Kontrollansvarig</h3>
                        <?php renderParticipantInformation($snapshot, $inspectorFields); ?>
                        <?php if (($snapshot['developer_attending'] ?? null) !== false): ?>
                            <h3>Byggherre</h3>
                            <?php renderParticipantInformation($snapshot, $developerFields); ?>
                            <?php if (!isset($snapshot['developer_attending'])): ?>
                                <p class="form-hint">Byggherrens närvaro har inte registrerats.</p>
                            <?php else: ?>
                                <p class="form-hint">Närvarande</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($savedAttendees || $visit['additional_attendees'] !== null && $visit['additional_attendees'] !== ''): ?>
                    <div class="protocol-section">
                        <h3>Övriga deltagare</h3>
                        <?php foreach ($savedAttendees as $attendee): ?>
                            <?php renderParticipantInformation($attendee, $attendeeFields); ?>
                        <?php endforeach; ?>
                        <?php if ($visit['additional_attendees'] !== null && $visit['additional_attendees'] !== ''): ?>
                            <p class="preserve"><?= h($visit['additional_attendees']) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <div class="protocol-section">
                <h2>Klimatförhållanden</h2>
                <?php if ($pdfRequested): ?>
                    <table class="pdf-data-table pdf-climate-table">
                        <thead>
                            <tr>
                                <?php foreach ($weatherFields as $definition): ?>
                                    <th><?= h($definition['label']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <?php foreach ($weatherFields as $field => $definition): ?>
                                    <?php $value = $visit[$field]; ?>
                                    <td><?= h($value === null ? 'Ej angivet' : ($definition['options'][(string) $value] ?? 'Okänt värde: ' . $value)) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        </tbody>
                    </table>
                <?php else: ?>
                    <dl class="participant-information">
                        <?php foreach ($weatherFields as $field => $definition): ?>
                            <?php $value = $visit[$field]; ?>
                            <div>
                                <dt><?= h($definition['label']) ?></dt>
                                <dd><?= h($value === null ? 'Ej angivet' : ($definition['options'][(string) $value] ?? 'Okänt värde: ' . $value)) ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            </div>
            <?php if ($visit['work_environment_plan_status'] !== null): ?>
                <div class="protocol-section">
                    <h2>Arbetsmiljö</h2>
                    <?php if ($pdfRequested): ?>
                        <dl class="participant-information">
                            <div>
                                <dt>Arbetsmiljöplan</dt>
                                <dd>
                                    <?= $visit['work_environment_plan_status'] === 'yes' ? 'JA' : 'SAKNAS' ?>
                                    <?php if ($visit['work_environment_plan_date'] !== null): ?>
                                        · Datum: <?= h($visit['work_environment_plan_date']) ?>
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <?php foreach (['p' => 'BAS-P', 'u' => 'BAS-U'] as $role => $label): ?>
                                <?php if (($visit['bas_' . $role . '_name'] ?? '') !== '' || ($visit['bas_' . $role . '_handler'] ?? '') !== ''): ?>
                                    <div>
                                        <dt><?= h($label) ?></dt>
                                        <dd><strong>Ansvarig:</strong> <?= h($visit['bas_' . $role . '_name'] ?: '–') ?> · <strong>Handläggare:</strong> <?= h($visit['bas_' . $role . '_handler'] ?: '–') ?></dd>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </dl>
                    <?php else: ?>
                        <dl class="participant-information">
                            <div>
                                <dt>Arbetsmiljöplan</dt>
                                <dd><?= $visit['work_environment_plan_status'] === 'yes' ? 'JA' : 'SAKNAS' ?></dd>
                            </div>
                            <?php if ($visit['work_environment_plan_date'] !== null): ?>
                                <div>
                                    <dt>Datum</dt>
                                    <dd><?= h($visit['work_environment_plan_date']) ?></dd>
                                </div>
                            <?php endif; ?>
                        </dl>
                        <?php foreach (['p' => 'BAS-P', 'u' => 'BAS-U'] as $role => $label): ?>
                            <?php if (($visit['bas_' . $role . '_name'] ?? '') !== '' || ($visit['bas_' . $role . '_handler'] ?? '') !== ''): ?>
                                <article class="start-notice-condition-result">
                                    <h3><?= h($label) ?></h3>
                                    <dl class="participant-information">
                                        <div><dt>Ansvarig</dt><dd><?= h($visit['bas_' . $role . '_name'] ?: '–') ?></dd></div>
                                        <div><dt>Handläggare</dt><dd><?= h($visit['bas_' . $role . '_handler'] ?: '–') ?></dd></div>
                                    </dl>
                                </article>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php if (trim((string) $visit['work_environment_comment']) !== ''): ?>
                    <div class="protocol-section protocol-section--flow">
                    <h3>Kommentar om arbetsmiljö</h3>
                    <p class="preserve"><?= h($visit['work_environment_comment']) ?></p>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($visit['control_plan_date'] !== null || $visit['control_plan_signing_status'] !== null): ?>
                <div class="protocol-section protocol-section--flow">
                <h2>Kontrollplan PBL</h2>
                <?php if ($pdfRequested): ?>
                    <dl class="participant-information">
                        <div>
                            <dt>Kontrollplan</dt>
                            <dd>
                                Datum: <?= h($visit['control_plan_date'] ?? 'Ej angivet') ?>
                                · Signering i fas med projektet: <?= $visit['control_plan_signing_status'] === 'yes' ? 'JA' : ($visit['control_plan_signing_status'] === 'no' ? 'NEJ' : 'Ej angivet') ?>
                            </dd>
                        </div>
                    </dl>
                <?php else: ?>
                    <dl class="participant-information">
                        <div><dt>Datum för aktuell kontrollplan</dt><dd><?= h($visit['control_plan_date'] ?? 'Ej angivet') ?></dd></div>
                        <div><dt>Signering i fas med projektet</dt><dd><?= $visit['control_plan_signing_status'] === 'yes' ? 'JA' : ($visit['control_plan_signing_status'] === 'no' ? 'NEJ' : 'Ej angivet') ?></dd></div>
                    </dl>
                <?php endif; ?>
                <?php if ($visit['control_plan_signing_status'] === 'no' && ($visit['control_plan_remark'] ?? '') !== ''): ?>
                    <p class="preserve"><strong>Anmärkning:</strong> <?= h($visit['control_plan_remark']) ?></p>
                <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php ob_start(); ?>
            <?php if ($savedStartNoticeConditionResults): ?>
                <div class="protocol-section protocol-section--list">
                    <h2>Villkor i startbesked</h2>
                    <div class="start-notice-condition-results">
                        <?php foreach ($savedStartNoticeConditionResults as $conditionResult): ?>
                            <?php if (is_array($conditionResult)): ?>
                                <?php $conditionStatus = ($conditionResult['status'] ?? '') === 'ok' ? 'OK' : 'EJ OK'; ?>
                                <?php if ($pdfRequested): ?>
                                    <article class="start-notice-condition-result">
                                        <div class="pdf-condition-row">
                                            <span><?= h((string) ($conditionResult['condition'] ?? '')) ?></span>
                                            <span><strong>Status:</strong> <?= h($conditionStatus) ?></span>
                                        </div>
                                        <?php if (trim((string) ($conditionResult['comment'] ?? '')) !== ''): ?>
                                            <p class="preserve pdf-condition-comment"><strong><?= ($conditionResult['status'] ?? '') === 'not_ok' ? 'Avvikelse' : 'Notering' ?>:</strong> <?= h((string) $conditionResult['comment']) ?></p>
                                        <?php endif; ?>
                                    </article>
                                <?php else: ?>
                                    <article class="start-notice-condition-result">
                                        <h3><?= h((string) ($conditionResult['condition'] ?? '')) ?></h3>
                                        <p><strong>Status:</strong> <?= h($conditionStatus) ?></p>
                                        <?php if (trim((string) ($conditionResult['comment'] ?? '')) !== ''): ?>
                                            <p class="preserve"><strong>Notering:</strong> <?= h((string) $conditionResult['comment']) ?></p>
                                        <?php endif; ?>
                                    </article>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php $startNoticeConditionsHtml = ob_get_clean(); ?>
            <?php if ($pdfRequested) { echo $startNoticeConditionsHtml; } ?>
            <?php foreach (['Projektering' => $savedDesignChecks, 'Produktion' => $savedProductionChecks] as $category => $savedChecks): ?>
                <?php if ($savedChecks): ?>
                        <div class="protocol-section protocol-section--checks">
                        <h2>Dokumenterade egenkontroller <?= h($category) ?></h2>
                        <?php if ($pdfRequested): ?>
                            <?php $checkRole = $category === 'Projektering' ? 'Projektör' : 'Entreprenör'; ?>
                            <table class="pdf-data-table pdf-checks-table">
                                <thead>
                                    <tr><th><?= h($checkRole) ?></th><th>Företag/namn</th><th>Status</th><th>Avvikelse</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($savedChecks as $check): ?>
                                        <tr>
                                            <td><?= h($check['designer']) ?></td>
                                            <td><?= h(($check['company'] ?? '') !== '' ? $check['company'] : '–') ?></td>
                                            <td><?= $check['status'] === 'ok' ? 'OK' : 'Anm' ?></td>
                                            <td><?= h($check['status'] === 'anm' ? ($check['deviation'] ?: '–') : '–') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <?php foreach ($savedChecks as $check): ?>
                                <article class="start-notice-condition-result">
                                    <h3><?= h($check['designer']) ?></h3>
                                    <?php if (($check['company'] ?? '') !== ''): ?>
                                        <p class="preserve"><strong>Företag/namn:</strong> <?= h($check['company']) ?></p>
                                    <?php endif; ?>
                                    <p><strong>Status:</strong> <?= $check['status'] === 'ok' ? 'OK' : 'Anm' ?></p>
                                    <?php if ($check['status'] === 'anm'): ?>
                                        <p class="preserve"><strong>Avvikelse:</strong> <?= h($check['deviation']) ?></p>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$pdfRequested) { echo $startNoticeConditionsHtml; } ?>
            <?php if (trim((string) $visit['notes']) !== ''): ?>
                <div class="protocol-section protocol-section--flow">
                <h2>Anteckningar</h2>
                <p class="preserve"><?= h($visit['notes']) ?></p>
                </div>
            <?php endif; ?>
        </section>
        <?php
        if ($pdfRequested) {
            $protocolHtml = ob_get_clean();
            ob_end_clean();
            require __DIR__ . '/vendor/autoload.php';
            $options = new \Dompdf\Options();
            $options->set('isRemoteEnabled', false);
            $options->set('isPhpEnabled', false);
            $pdf = new \Dompdf\Dompdf($options);
            $pdfStyles = file_get_contents(__DIR__ . '/pdf.css');
            if ($pdfStyles === false) {
                throw new RuntimeException('PDF-formatmallen kunde inte läsas.');
            }
            $pdf->loadHtml('<!doctype html><html lang="sv"><head><meta charset="utf-8"><style>' . $pdfStyles . '</style></head><body>' . $protocolHtml . '</body></html>', 'UTF-8');
            $pdf->setPaper('A4');
            $pdf->render();
            $canvas = $pdf->getCanvas();
            $footerFont = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            $footerColor = [0.35, 0.44, 0.36];
            $footerY = $canvas->get_height() - 27;
            $canvas->page_line(40, $canvas->get_height() - 42, $canvas->get_width() - 40, $canvas->get_height() - 42, $footerColor, 0.5);
            $canvas->page_text(40, $footerY, 'HRC Bygg och Projekt AB', $footerFont, 8, $footerColor);
            $canvas->page_text($canvas->get_width() - 115, $footerY, 'Sida {PAGE_NUM}/{PAGE_COUNT}', $footerFont, 8, $footerColor);
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            $pdf->stream('platsbesok-' . $visitId . '.pdf', ['Attachment' => false]);
            exit;
        }
        ?>
    <?php else: ?>
        <a class="back" href="index.php">← Till översikten</a>
        <div class="page-heading">
            <span class="eyebrow"><?= $page === 'projects' ? '01 / PROJEKT' : '02 / PLATSBESÖK' ?></span>
            <h1><?= $page === 'projects' ? 'Dina projekt' : 'Platsbesöksprotokoll' ?></h1>
            <p class="lead"><?= $page === 'projects' ? 'Skapa nya projekt eller uppdatera befintliga.' : 'Skapa och visa protokoll från platsbesök.' ?></p>
        </div>
        <?php if ($error !== ''): ?><div class="notice error" role="alert"><?= h($error) ?></div><?php endif; ?>
        <?php if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['saved']) && $error === ''): ?><div class="notice success" role="status">Sparat!</div><?php endif; ?>
        <div class="content-grid<?= $page === 'visits' ? ' visits-layout' : '' ?>">
            <?php if ($page === 'projects'): ?>
                <section class="panel">
                    <h2><?= $editId ? 'Redigera projekt' : 'Nytt projekt' ?></h2>
                    <form method="post" class="form">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                        <input type="hidden" name="action" value="save_project">
                        <input type="hidden" name="id" value="<?= $editId ? h((string) $editId) : '' ?>">
                        <?php foreach (array_slice($projectTextFields, 0, 5, true) as $field => $label): ?>
                            <label for="<?= h($field) ?>"><?= h($label) ?></label>
                            <input id="<?= h($field) ?>" name="<?= h($field) ?>" maxlength="200" value="<?= h($projectDetails[$field]) ?>" <?= $field === 'name' ? 'required' : '' ?>>
                        <?php endforeach; ?>
                        <fieldset>
                            <legend>Byggherre</legend>
                            <?php foreach (array_slice($projectTextFields, 5, 3, true) as $field => $label): ?>
                                <label for="<?= h($field) ?>"><?= h($label) ?></label>
                                <input id="<?= h($field) ?>" name="<?= h($field) ?>" type="<?= $field === 'developer_email' ? 'email' : 'text' ?>" maxlength="<?= $field === 'developer_email' ? 254 : 200 ?>" value="<?= h($projectDetails[$field]) ?>">
                            <?php endforeach; ?>
                        </fieldset>
                        <fieldset>
                            <legend>Kontrollansvarig</legend>
                            <?php foreach (array_slice($projectTextFields, 8, 3, true) as $field => $label): ?>
                                <label for="<?= h($field) ?>"><?= h($label) ?></label>
                                <input id="<?= h($field) ?>" name="<?= h($field) ?>" type="<?= $field === 'inspector_email' ? 'email' : 'text' ?>" maxlength="<?= $field === 'inspector_email' ? 254 : 200 ?>" value="<?= h($projectDetails[$field]) ?>">
                            <?php endforeach; ?>
                        </fieldset>
                        <?php foreach ($projectDateFields as $field => $label): ?>
                            <label for="<?= h($field) ?>"><?= h($label) ?></label>
                            <input id="<?= h($field) ?>" name="<?= h($field) ?>" type="date" min="1000-01-01" value="<?= h((string) $projectDetails[$field]) ?>">
                            <?php if ($field === 'technical_consultation_date'): ?>
                                <label class="checkbox"><input type="checkbox" name="technical_consultation_not_required" value="1" <?= $projectDetails['technical_consultation_not_required'] ? 'checked' : '' ?>> Tekniskt samråd har inte behövts</label>
                                <small class="form-hint">Om rutan är markerad sparas inget datum för tekniskt samråd.</small>
                            <?php elseif ($field === 'start_notice_date'): ?>
                                <label class="checkbox"><input id="start_notice_conditions" type="checkbox" name="start_notice_conditions" value="1" aria-controls="start-notice-conditions-fields" aria-expanded="<?= $projectDetails['start_notice_conditions'] ? 'true' : 'false' ?>" <?= $projectDetails['start_notice_conditions'] ? 'checked' : '' ?>> Det finns villkor i startbeskedet</label>
                                <div id="start-notice-conditions-fields" <?= !$projectDetails['start_notice_conditions'] ? 'hidden' : '' ?>>
                                    <label for="start_notice_conditions_details">Villkor i startbesked</label>
                                    <textarea id="start_notice_conditions_details" name="start_notice_conditions_details" rows="4"><?= h($projectDetails['start_notice_conditions_details']) ?></textarea>
                                    <small class="form-hint">Ange ett villkor per rad.</small>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <label for="description">Beskrivning <span class="optional">valfritt</span></label>
                        <textarea id="description" name="description" rows="5"><?= h($projectDetails['description']) ?></textarea>
                        <button class="button" type="submit">Spara projekt <span aria-hidden="true">→</span></button>
                        <?php if ($editId): ?><a class="back" href="?page=projects">Avbryt redigering</a><?php endif; ?>
                    </form>
                </section>
                <section class="panel">
                    <h2>Befintliga projekt <span class="count"><?= count($projects) ?></span></h2>
                    <?php if (!$projects): ?><p class="empty">Inga projekt ännu. Skapa ditt första projekt här intill.</p><?php endif; ?>
                    <?php foreach ($projects as $project): ?>
                        <article class="list-item">
                            <div><h3><?= h($project['name']) ?></h3><?php if ($project['description'] !== ''): ?><p class="preserve"><?= h($project['description']) ?></p><?php endif; ?></div>
                            <a class="item-link" href="?page=projects&amp;id=<?= h((string) $project['id']) ?>">Redigera →</a>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php else: ?>
                <section class="panel">
                    <h2>Välj projekt</h2>
                    <?php if (!$projects): ?>
                        <p class="empty">Skapa ett projekt innan du skriver ett protokoll.</p>
                        <a class="item-link" href="?page=projects">Skapa projekt →</a>
                    <?php else: ?>
                        <noscript>
                            <form method="get" class="form">
                                <input type="hidden" name="page" value="visits">
                                <label for="load_project_id">Välj projekt för att visa projektuppgifter</label>
                                <select id="load_project_id" name="project_id" required>
                                    <option value="">Välj projekt</option>
                                    <?php foreach ($projects as $project): ?>
                                        <option value="<?= h((string) $project['id']) ?>" <?= $selectedProject === (string) $project['id'] ? 'selected' : '' ?>><?= h($project['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="button" type="submit">Visa projektuppgifter</button>
                            </form>
                        </noscript>
                        <div class="form">
                            <label for="project_id">Projekt</label>
                            <select id="project_id" name="project_id" form="visit-form" required>
                                <option value="">Välj projekt</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?= h((string) $project['id']) ?>" <?= $selectedProject === (string) $project['id'] ? 'selected' : '' ?>><?= h($project['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                </section>
                <section class="panel">
                    <h2>Tidigare platsbesök</h2>
                    <div aria-live="polite">
                    <p id="visit-selection-hint" class="empty" <?= in_array($selectedProject, array_map('strval', array_column($projects, 'id')), true) ? 'hidden' : '' ?>>Välj ett projekt för att se tidigare platsbesök.</p>
                    <?php foreach ($projects as $project): ?>
                        <?php $projectVisits = $visitsByProject[$project['id']] ?? []; ?>
                        <section data-visit-project="<?= h((string) $project['id']) ?>" <?= $selectedProject !== (string) $project['id'] ? 'hidden' : '' ?>>
                        <p class="form-hint">Antal platsbesök: <?= count($projectVisits) ?></p>
                        <?php if (!$projectVisits): ?><p class="empty">Inga platsbesök har dokumenterats för projektet ännu.</p><?php endif; ?>
                        <?php foreach ($projectVisits as $visit): ?>
                        <article class="visit-item">
                            <span class="visit-date"><?= h($visit['visit_date']) ?></span>
                            <h3><a class="visit-link" href="?page=visit&amp;id=<?= h((string) $visit['id']) ?>" target="_blank" rel="noopener">Platsbesök <?= $visit['number'] ?> <span class="form-hint">(öppnas i ny flik)</span></a></h3>
                        </article>
                        <?php endforeach; ?>
                        </section>
                    <?php endforeach; ?>
                    </div>
                </section>
                <section class="panel">
                    <h2>Nytt protokoll</h2>
                    <?php if (!$projects): ?>
                        <p class="empty">Skapa ett projekt innan du skriver ett protokoll.</p>
                        <a class="item-link" href="?page=projects">Skapa projekt →</a>
                    <?php else: ?>
                        <form id="visit-form" method="post" class="form" novalidate>
                            <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                            <input type="hidden" name="action" value="save_visit">
                            <div id="visit-project-details" aria-live="polite">
                                <?php foreach ($projects as $project): ?>
                                    <section data-visit-project="<?= h((string) $project['id']) ?>" <?= $selectedProject !== (string) $project['id'] ? 'hidden' : '' ?>>
                                        <h3>Projektuppgifter</h3>
                                        <?php renderProjectInformation($project, $projectTextFields, $projectDateFields); ?>
                                    </section>
                                <?php endforeach; ?>
                            </div>
                            <details class="visit-group" <?= $error !== '' ? 'open' : '' ?>>
                                <summary>Datum för besöket</summary>
                                <fieldset class="visit-group-content" aria-label="Datum för besöket">
                                    <label for="visit_date">Datum</label>
                                    <input id="visit_date" name="visit_date" type="date" min="1000-01-01" value="<?= h($visitDate) ?>" required>
                                </fieldset>
                                <button class="visit-group-collapse" type="button" aria-label="Fäll ihop Datum för besöket"><span aria-hidden="true">↑</span></button>
                            </details>
                            <details class="visit-group" <?= $error !== '' || isset($_POST['add_attendee']) || isset($_POST['remove_attendee']) ? 'open' : '' ?>>
                                <summary>Närvarande</summary>
                                <fieldset class="visit-group-content" aria-label="Närvarande">
                                    <div id="visit-participants" aria-live="polite">
                                        <?php foreach ($projects as $project): ?>
                                            <section data-visit-project="<?= h((string) $project['id']) ?>" <?= $selectedProject !== (string) $project['id'] ? 'hidden' : '' ?>>
                                                <h4>Kontrollansvarig</h4>
                                                <?php renderParticipantInformation($project, $inspectorFields); ?>
                                                <?php if (trim($project['inspector_name']) === ''): ?>
                                                    <p class="notice error">Kontrollansvarigs namn saknas. <a href="?page=projects&amp;id=<?= h((string) $project['id']) ?>">Redigera projektet</a> innan protokollet sparas.</p>
                                                <?php endif; ?>
                                                <?php if (developerLabel($project) !== ''): ?>
                                                    <label class="checkbox">
                                                        <input type="checkbox" name="developer_absent[<?= h((string) $project['id']) ?>]" value="1" aria-controls="developer-participant-<?= h((string) $project['id']) ?>" <?= isset($developerAbsent[$project['id']]) ? 'checked' : '' ?> <?= $selectedProject !== (string) $project['id'] ? 'disabled' : '' ?>>
                                                        Byggherren är inte närvarande
                                                    </label>
                                                    <div id="developer-participant-<?= h((string) $project['id']) ?>" <?= isset($developerAbsent[$project['id']]) ? 'hidden' : '' ?>>
                                                        <h4>Byggherre</h4>
                                                        <?php renderParticipantInformation($project, $developerFields); ?>
                                                    </div>
                                                <?php else: ?>
                                                    <p class="form-hint">Byggherre saknas i projektet. <a href="?page=projects&amp;id=<?= h((string) $project['id']) ?>">Redigera projektet</a> för att lägga till en byggherre.</p>
                                                <?php endif; ?>
                                            </section>
                                        <?php endforeach; ?>
                                    </div>
                                    <div>
                                        <h3>Övriga</h3>
                                        <div id="attendee-list" aria-live="polite">
                                            <?php foreach ($visitAttendees as $index => $attendee): ?>
                                                <?php renderAddedAttendee((string) $index, $attendee, $attendeeFields); ?>
                                            <?php endforeach; ?>
                                        </div>
                                        <fieldset class="attendee-row">
                                            <?php foreach ($attendeeFields as $field => $label): ?>
                                                <div>
                                                    <label for="pending-<?= h($field) ?>"><?= h($label) ?></label>
                                                    <input id="pending-<?= h($field) ?>" name="pending_attendee[<?= h($field) ?>]" data-attendee-field="<?= h($field) ?>" type="<?= $field === 'email' ? 'email' : 'text' ?>" maxlength="<?= $field === 'email' ? 254 : 200 ?>" value="<?= h($pendingAttendee[$field]) ?>">
                                                </div>
                                            <?php endforeach; ?>
                                        </fieldset>
                                        <template id="attendee-template"><?php renderAddedAttendee('__INDEX__', $emptyAttendee, $attendeeFields); ?></template>
                                        <button id="add-attendee" class="text-button item-link" type="submit" name="add_attendee" value="1" formnovalidate>+ Lägg till deltagare</button>
                                        <p id="attendee-feedback" class="form-hint" role="status"></p>
                                        <?php if ($legacyAttendees !== ''): ?>
                                            <label for="additional_attendees">Deltagare från tidigare formulär</label>
                                            <textarea id="additional_attendees" name="additional_attendees" rows="3"><?= h($legacyAttendees) ?></textarea>
                                        <?php endif; ?>
                                    </div>
                                </fieldset>
                                <button class="visit-group-collapse" type="button" aria-label="Fäll ihop Närvarande"><span aria-hidden="true">↑</span></button>
                            </details>
                            <details class="visit-group" <?= $error !== '' ? 'open' : '' ?>>
                                <summary>Klimatförhållanden</summary>
                                <fieldset class="visit-group-content" aria-label="Klimatförhållanden">
                                    <?php foreach ($weatherFields as $field => $definition): ?>
                                        <label for="<?= h($field) ?>"><?= h($definition['label']) ?></label>
                                        <select id="<?= h($field) ?>" name="<?= h($field) ?>">
                                            <option value="">Välj <?= h(strtolower($definition['label'])) ?></option>
                                            <?php foreach ($definition['options'] as $value => $label): ?>
                                                <option value="<?= h((string) $value) ?>" <?= $weather[$field] === (string) $value ? 'selected' : '' ?>><?= h($label) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endforeach; ?>
                                </fieldset>
                                <button class="visit-group-collapse" type="button" aria-label="Fäll ihop Klimatförhållanden"><span aria-hidden="true">↑</span></button>
                            </details>
                            <?php foreach ($projects as $project): ?>
                                <?php if (!empty($project['start_notice_conditions'])): ?>
                                    <section data-visit-project="<?= h((string) $project['id']) ?>" <?= $selectedProject !== (string) $project['id'] ? 'hidden' : '' ?>>
                                        <details class="visit-group">
                                            <summary>Villkor i startbesked</summary>
                                            <div class="visit-group-content">
                                                <?php $conditionItems = startNoticeConditionItems($project); ?>
                                                <?php if ($conditionItems): ?>
                                                    <?php foreach ($conditionItems as $index => $condition): ?>
                                                        <?php $conditionResult = $startNoticeConditionResults[$index] ?? ['status' => '', 'comment' => '']; ?>
                                                        <div class="condition-card start-notice-condition">
                                                            <p class="preserve"><?= h($condition) ?></p>
                                                            <fieldset class="radio-options" aria-label="Status för villkor">
                                                                <label class="checkbox"><input type="radio" name="start_notice_condition_results[<?= h((string) $index) ?>][status]" value="ok" required <?= ($conditionResult['status'] ?? '') === 'ok' ? 'checked' : '' ?> <?= $selectedProject !== (string) $project['id'] ? 'disabled' : '' ?>> OK</label>
                                                                <label class="checkbox"><input type="radio" name="start_notice_condition_results[<?= h((string) $index) ?>][status]" value="not_ok" required <?= ($conditionResult['status'] ?? '') === 'not_ok' ? 'checked' : '' ?> <?= $selectedProject !== (string) $project['id'] ? 'disabled' : '' ?>> EJ OK</label>
                                                            </fieldset>
                                                            <label for="start-notice-condition-comment-<?= h((string) $project['id']) ?>-<?= h((string) $index) ?>">Notering</label>
                                                            <textarea id="start-notice-condition-comment-<?= h((string) $project['id']) ?>-<?= h((string) $index) ?>" name="start_notice_condition_results[<?= h((string) $index) ?>][comment]" rows="3" maxlength="5000" <?= $selectedProject !== (string) $project['id'] ? 'disabled' : '' ?>><?= h($conditionResult['comment'] ?? '') ?></textarea>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <p class="form-hint">Villkoren i startbeskedet har inte beskrivits.</p>
                                                <?php endif; ?>
                                            </div>
                                            <button class="visit-group-collapse" type="button" aria-label="Fäll ihop Villkor i startbesked"><span aria-hidden="true">↑</span></button>
                                        </details>
                                    </section>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <details class="visit-group" <?= $error !== '' ? 'open' : '' ?>>
                                <summary>Arbetsmiljö</summary>
                                <fieldset class="visit-group-content" aria-label="Arbetsmiljö">
                                    <div class="condition-card">
                                        <fieldset class="radio-options">
                                            <legend>Arbetsmiljöplan</legend>
                                            <label class="checkbox"><input type="radio" name="work_environment_plan_status" value="yes" required <?= $workEnvironmentPlanStatus === 'yes' ? 'checked' : '' ?>> JA</label>
                                            <span id="work-environment-plan-missing"><label class="checkbox"><input type="radio" name="work_environment_plan_status" value="missing" required <?= $workEnvironmentPlanStatus === 'missing' ? 'checked' : '' ?>> SAKNAS</label></span>
                                            <div id="work-environment-plan-date-group" <?= $workEnvironmentPlanStatus !== 'yes' ? 'hidden' : '' ?>>
                                                <label for="work_environment_plan_date">Datum</label>
                                                <input id="work_environment_plan_date" name="work_environment_plan_date" type="date" min="1000-01-01" value="<?= h($workEnvironmentPlanDate) ?>" <?= $workEnvironmentPlanStatus === 'yes' ? 'required' : '' ?>>
                                            </div>
                                            <button id="work-environment-plan-change" class="text-button item-link" type="button" hidden>Ändra val</button>
                                        </fieldset>
                                    </div>
                                    <?php foreach (['p' => 'BAS-P', 'u' => 'BAS-U'] as $role => $label): ?>
                                        <div class="condition-card">
                                            <fieldset>
                                                <legend><?= h($label) ?></legend>
                                                <label for="bas_<?= h($role) ?>_name">Ansvarig <?= h($label) ?></label>
                                                <input id="bas_<?= h($role) ?>_name" name="bas_<?= h($role) ?>_name" maxlength="200" value="<?= h($workEnvironmentValues['bas_' . $role . '_name']) ?>">
                                                <label for="bas_<?= h($role) ?>_handler">Handläggare</label>
                                                <input id="bas_<?= h($role) ?>_handler" name="bas_<?= h($role) ?>_handler" maxlength="200" value="<?= h($workEnvironmentValues['bas_' . $role . '_handler']) ?>">
                                            </fieldset>
                                        </div>
                                    <?php endforeach; ?>
                                    <div class="condition-card work-environment-comment">
                                        <label for="work_environment_comment">Kommentar om arbetsmiljö</label>
                                        <textarea id="work_environment_comment" name="work_environment_comment" rows="4" maxlength="5000"><?= h($workEnvironmentComment) ?></textarea>
                                    </div>
                                </fieldset>
                                <button class="visit-group-collapse" type="button" aria-label="Fäll ihop Arbetsmiljö"><span aria-hidden="true">↑</span></button>
                            </details>
                            <details class="visit-group" <?= $error !== '' ? 'open' : '' ?>>
                                <summary>Kontrollplan PBL</summary>
                                <div class="visit-group-content">
                                    <div class="condition-card">
                                        <label for="control_plan_date">Datum för aktuell kontrollplan</label>
                                        <input id="control_plan_date" name="control_plan_date" type="date" min="1000-01-01" max="9999-12-31" required value="<?= h($controlPlanDate) ?>">
                                    </div>
                                    <div class="condition-card">
                                        <fieldset class="radio-options">
                                            <legend>Är signeringen av kontrollplanen i fas med projektet?</legend>
                                            <label class="checkbox"><input type="radio" name="control_plan_signing_status" value="yes" required <?= $controlPlanSigningStatus === 'yes' ? 'checked' : '' ?>> JA</label>
                                            <label class="checkbox"><input type="radio" name="control_plan_signing_status" value="no" required <?= $controlPlanSigningStatus === 'no' ? 'checked' : '' ?>> NEJ</label>
                                        </fieldset>
                                        <div id="control-plan-remark-group" class="design-check-deviation">
                                            <label for="control_plan_remark">Anmärkning</label>
                                            <textarea id="control_plan_remark" name="control_plan_remark" rows="3" maxlength="5000" <?= $controlPlanSigningStatus === 'no' ? 'required' : '' ?>><?= h($controlPlanRemark) ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                <button class="visit-group-collapse" type="button" aria-label="Fäll ihop Kontrollplan PBL"><span aria-hidden="true">↑</span></button>
                            </details>
                            <?php foreach ($checkGroups as $type => $group): ?>
                            <?php $heading = 'Dokumenterade egenkontroller ' . ucfirst($group['category']); ?>
                            <details class="visit-group" data-check-group="<?= h($type) ?>" data-actor="<?= h($group['actor']) ?>" <?= $error !== '' || isset($_POST['add_' . $type . '_check']) || isset($_POST['remove_' . $type . '_check']) ? 'open' : '' ?>>
                                <summary><?= h($heading) ?></summary>
                                <div class="visit-group-content">
                                    <div data-check-list aria-live="polite">
                                        <?php foreach ($group['checks'] as $index => $check): ?>
                                            <?php renderDesignCheck((string) $index, $check, $type, $group['actor']); ?>
                                        <?php endforeach; ?>
                                    </div>
                                    <template data-check-template><?php renderDesignCheck('__INDEX__', ['designer' => '', 'company' => '', 'status' => '', 'deviation' => ''], $type, $group['actor']); ?></template>
                                    <div class="condition-card" data-pending-check>
                                        <div class="design-check-row">
                                            <div class="design-check-designer">
                                                <label for="pending-<?= h($type) ?>-check-designer"><?= h(ucfirst($group['actor'])) ?></label>
                                                <select id="pending-<?= h($type) ?>-check-designer" name="pending_<?= h($type) ?>_check[designer]" data-check-designer>
                                                    <option value="">Välj <?= h($group['actor']) ?></option>
                                                    <?php foreach ($group['options'] as $designer): ?>
                                                        <option value="<?= h($designer) ?>" <?= $group['pending']['designer'] === $designer ? 'selected' : '' ?>><?= h($designer) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div data-check-company-group class="design-check-designer">
                                                <label for="pending-<?= h($type) ?>-check-company">Företag/namn</label>
                                                <input id="pending-<?= h($type) ?>-check-company" name="pending_<?= h($type) ?>_check[company]" data-check-company maxlength="200" aria-required="true" value="<?= h($group['pending']['company']) ?>">
                                            </div>
                                            <fieldset class="radio-options" aria-label="Resultat för egenkontroll">
                                                <label class="checkbox"><input type="radio" name="pending_<?= h($type) ?>_check[status]" value="ok" <?= $group['pending']['status'] === 'ok' ? 'checked' : '' ?>> OK</label>
                                                <label class="checkbox"><input type="radio" name="pending_<?= h($type) ?>_check[status]" value="anm" <?= $group['pending']['status'] === 'anm' ? 'checked' : '' ?>> Anm</label>
                                            </fieldset>
                                        </div>
                                        <div data-check-deviation class="design-check-deviation">
                                            <label for="pending-<?= h($type) ?>-check-text">Beskriv avvikelsen</label>
                                            <textarea id="pending-<?= h($type) ?>-check-text" name="pending_<?= h($type) ?>_check[deviation]" data-check-text rows="3" maxlength="5000"><?= h($group['pending']['deviation']) ?></textarea>
                                        </div>
                                        <button data-check-add class="text-button item-link" type="submit" name="add_<?= h($type) ?>_check" value="1" formnovalidate>+ Lägg till <?= h($group['actor']) ?></button>
                                        <button data-check-clear class="text-button item-link" type="button" hidden>Rensa val</button>
                                        <p data-check-feedback class="form-hint" role="status"></p>
                                    </div>
                                </div>
                                <button class="visit-group-collapse" type="button" aria-label="Fäll ihop <?= h($heading) ?>"><span aria-hidden="true">↑</span></button>
                            </details>
                            <?php endforeach; ?>
                            <div class="visit-form-actions">
                                <button class="button" type="submit">Spara protokoll <span aria-hidden="true">→</span></button>
                                <button class="button" type="submit" name="save_and_print" value="1" formtarget="_blank">Spara och Skriv ut <span aria-hidden="true">↗</span></button>
                            </div>
                            <p class="form-hint">Spara och Skriv ut öppnar PDF i en ny flik. Formuläret ligger kvar här; spara det inte igen om du inte vill skapa ett nytt protokoll.</p>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</main>
<?php if ($authenticated && $page === 'visits' && $projects): ?>
<script>
    const projectSelect = document.getElementById('project_id');
    const projectSections = document.querySelectorAll('[data-visit-project]');
    const attendeeList = document.getElementById('attendee-list');
    const attendeeTemplate = document.getElementById('attendee-template');
    const pendingInputs = document.querySelectorAll('input[name^="pending_attendee"]');
    const attendeeFeedback = document.getElementById('attendee-feedback');
    const visitForm = document.getElementById('visit-form');
    const workEnvironmentPlanStatusInputs = document.querySelectorAll('input[name="work_environment_plan_status"]');
    const workEnvironmentPlanMissing = document.getElementById('work-environment-plan-missing');
    const workEnvironmentPlanChange = document.getElementById('work-environment-plan-change');
    const workEnvironmentPlanDateGroup = document.getElementById('work-environment-plan-date-group');
    const workEnvironmentPlanDateInput = document.getElementById('work_environment_plan_date');
    const controlPlanStatusInputs = document.querySelectorAll('input[name="control_plan_signing_status"]');
    const controlPlanRemarkGroup = document.getElementById('control-plan-remark-group');
    const controlPlanRemark = document.getElementById('control_plan_remark');
    visitForm.noValidate = false;
    let nextAttendeeIndex = attendeeList.children.length;
    visitForm.addEventListener('invalid', function (event) {
        const group = event.target.closest('details.visit-group');
        if (group) {
            group.open = true;
        }
    }, true);
    function updateWorkEnvironmentPlanDate() {
        let planExists = false;
        workEnvironmentPlanStatusInputs.forEach(function (input) {
            planExists = planExists || (input.checked && input.value === 'yes');
        });
        workEnvironmentPlanMissing.hidden = planExists;
        workEnvironmentPlanChange.hidden = !planExists;
        workEnvironmentPlanDateGroup.hidden = !planExists;
        workEnvironmentPlanDateInput.required = planExists;
    }
    workEnvironmentPlanStatusInputs.forEach(function (input) {
        input.addEventListener('change', updateWorkEnvironmentPlanDate);
    });
    workEnvironmentPlanChange.addEventListener('click', function () {
        workEnvironmentPlanStatusInputs.forEach(function (input) { input.checked = false; });
        updateWorkEnvironmentPlanDate();
        workEnvironmentPlanStatusInputs[0].focus();
    });
    updateWorkEnvironmentPlanDate();
    function updateControlPlanRemark() {
        const notInPhase = Array.from(controlPlanStatusInputs).some(function (input) {
            return input.checked && input.value === 'no';
        });
        controlPlanRemarkGroup.hidden = !notInPhase;
        controlPlanRemark.required = notInPhase;
        controlPlanRemark.setCustomValidity(notInPhase && controlPlanRemark.value !== '' && !controlPlanRemark.value.trim() ? 'Ange en anmärkning.' : '');
    }
    controlPlanStatusInputs.forEach(function (input) {
        input.addEventListener('change', updateControlPlanRemark);
    });
    controlPlanRemark.addEventListener('input', updateControlPlanRemark);
    updateControlPlanRemark();
    document.querySelectorAll('[data-check-group]').forEach(function (group) {
        const type = group.dataset.checkGroup;
        const actor = group.dataset.actor;
        const designCheckList = group.querySelector('[data-check-list]');
        const designCheckTemplate = group.querySelector('[data-check-template]');
        const pendingDesignCheck = group.querySelector('[data-pending-check]');
        const designCheckDesigner = group.querySelector('[data-check-designer]');
        const designCheckCompanyGroup = group.querySelector('[data-check-company-group]');
        const designCheckCompany = group.querySelector('[data-check-company]');
        const designCheckDeviation = group.querySelector('[data-check-deviation]');
        const designCheckText = group.querySelector('[data-check-text]');
        const designCheckAdd = group.querySelector('[data-check-add]');
        const designCheckClear = group.querySelector('[data-check-clear]');
        const designCheckFeedback = group.querySelector('[data-check-feedback]');
        let nextDesignCheckIndex = Array.from(designCheckList.children).reduce(function (next, item) {
            return Math.max(next, Number(item.dataset.designCheckIndex) + 1);
        }, 0);
        function pendingDesignStatus() {
            const status = pendingDesignCheck.querySelector('input[type="radio"]:checked');
            return status ? status.value : '';
        }
        function updatePendingDesignCheck() {
            const status = pendingDesignStatus();
            designCheckCompanyGroup.hidden = !designCheckDesigner.value;
            designCheckDeviation.hidden = status !== 'anm';
            designCheckAdd.hidden = !status;
            designCheckClear.hidden = !designCheckDesigner.value && !designCheckCompany.value.trim() && !status && !designCheckText.value.trim();
        }
        function clearPendingDesignCheck() {
            designCheckDesigner.value = '';
            designCheckCompany.value = '';
            pendingDesignCheck.querySelectorAll('input[type="radio"]').forEach(function (input) { input.checked = false; });
            designCheckText.value = '';
            updatePendingDesignCheck();
        }
        function addDesignCheck() {
            const status = pendingDesignStatus();
            const designer = designCheckDesigner.value;
            const company = designCheckCompany.value.trim();
            const deviation = status === 'anm' ? designCheckText.value.trim() : '';
            if (!designer || !status) {
                designCheckFeedback.textContent = 'Välj ' + actor + ' och OK eller Anm.';
                designCheckDesigner.focus();
                return;
            }
            if (!company) {
                designCheckFeedback.textContent = 'Ange företag/namn innan du lägger till ' + actor + 'en.';
                designCheckCompany.focus();
                return;
            }
            if (status === 'anm' && !deviation) {
                designCheckFeedback.textContent = 'Beskriv avvikelsen innan du lägger till ' + actor + 'en.';
                designCheckText.focus();
                return;
            }
            const item = designCheckTemplate.content.cloneNode(true);
            const card = item.querySelector('.design-check');
            card.dataset.designCheckIndex = String(nextDesignCheckIndex);
            card.querySelectorAll('[name], button[value]').forEach(function (element) {
                ['name', 'value'].forEach(function (attribute) {
                    if (element.hasAttribute(attribute)) {
                        element.setAttribute(attribute, element.getAttribute(attribute).replace('__INDEX__', String(nextDesignCheckIndex)));
                    }
                });
            });
            const values = { designer: designer, company: company, status: status, deviation: deviation };
            card.querySelectorAll('[data-design-check-field]').forEach(function (input) {
                input.value = values[input.dataset.designCheckField];
            });
            card.querySelector('[data-design-check-display="designer"]').textContent = designer;
            card.querySelector('[data-design-check-display="company"]').textContent = company;
            card.querySelector('[data-design-check-display="status"]').textContent = status === 'ok' ? 'OK' : 'Anm';
            card.querySelector('[data-design-check-display="deviation"]').textContent = deviation;
            card.querySelector('[data-design-check-deviation]').hidden = status !== 'anm';
            nextDesignCheckIndex++;
            designCheckList.appendChild(item);
            clearPendingDesignCheck();
            designCheckFeedback.textContent = (type === 'design' ? 'Projektören' : 'Entreprenören') + ' har lagts till. Spara protokollet för att spara listan.';
            designCheckDesigner.focus();
        }
        pendingDesignCheck.addEventListener('change', function (event) {
            updatePendingDesignCheck();
            if (event.target !== designCheckCompany && designCheckDesigner.value && designCheckCompany.value.trim() && pendingDesignStatus() === 'ok') {
                addDesignCheck();
            } else {
                designCheckFeedback.textContent = '';
            }
        });
        designCheckCompany.addEventListener('input', function () {
            designCheckFeedback.textContent = '';
            updatePendingDesignCheck();
        });
        designCheckText.addEventListener('input', function () {
            designCheckFeedback.textContent = '';
            updatePendingDesignCheck();
        });
        designCheckAdd.addEventListener('click', function (event) {
            event.preventDefault();
            addDesignCheck();
        });
        designCheckClear.addEventListener('click', function () {
            clearPendingDesignCheck();
            designCheckFeedback.textContent = '';
            designCheckDesigner.focus();
        });
        updatePendingDesignCheck();
        if (designCheckDesigner.value && designCheckCompany.value.trim() && pendingDesignStatus() === 'ok') {
            addDesignCheck();
        }
        designCheckList.addEventListener('click', function (event) {
            const button = event.target.closest('button[name="remove_' + type + '_check"]');
            if (button) {
                event.preventDefault();
                button.closest('.design-check').remove();
                designCheckFeedback.textContent = (type === 'design' ? 'Projektören' : 'Entreprenören') + ' har tagits bort från listan.';
                designCheckDesigner.focus();
            }
        });
        visitForm.addEventListener('submit', function (event) {
            if (!event.defaultPrevented && (designCheckDesigner.value || designCheckCompany.value.trim() || pendingDesignStatus() || designCheckText.value.trim())) {
                event.preventDefault();
                group.open = true;
                designCheckFeedback.textContent = 'Lägg till ' + actor + 'en eller rensa valet innan du sparar protokollet.';
                designCheckDesigner.focus();
            }
        });
    });
    document.querySelectorAll('.visit-group-collapse').forEach(function (button) {
        button.addEventListener('click', function () {
            const group = button.closest('details.visit-group');
            group.open = false;
            group.querySelector('summary').focus();
        });
    });
    document.getElementById('add-attendee').addEventListener('click', function (event) {
        event.preventDefault();
        const values = {};
        let filled = false;
        for (const input of pendingInputs) {
            if (!input.reportValidity()) {
                attendeeFeedback.textContent = 'Kontrollera deltagaruppgifterna.';
                return;
            }
            values[input.dataset.attendeeField] = input.value.trim();
            filled = filled || values[input.dataset.attendeeField] !== '';
        }
        if (!filled) {
            attendeeFeedback.textContent = 'Fyll i minst ett deltagarfält innan du lägger till deltagaren.';
            return;
        }
        const item = attendeeTemplate.content.cloneNode(true);
        item.querySelectorAll('[name], button[value]').forEach(function (element) {
            ['name', 'value'].forEach(function (attribute) {
                if (element.hasAttribute(attribute)) {
                    element.setAttribute(attribute, element.getAttribute(attribute).replace('__INDEX__', String(nextAttendeeIndex)));
                }
            });
        });
        item.querySelectorAll('input[data-attendee-field]').forEach(function (input) {
            input.value = values[input.dataset.attendeeField];
        });
        item.querySelectorAll('dd[data-attendee-field]').forEach(function (field) {
            field.textContent = values[field.dataset.attendeeField] || '–';
        });
        attendeeList.appendChild(item);
        nextAttendeeIndex++;
        pendingInputs.forEach(function (input) { input.value = ''; });
        attendeeFeedback.textContent = 'Deltagaren har lagts till. Spara protokollet för att spara deltagarlistan.';
        pendingInputs[0].focus();
    });
    attendeeList.addEventListener('click', function (event) {
        const button = event.target.closest('button[name="remove_attendee"]');
        if (button) {
            event.preventDefault();
            button.closest('.added-attendee').remove();
            attendeeFeedback.textContent = 'Deltagaren har tagits bort från listan.';
        }
    });
    visitForm.addEventListener('submit', function (event) {
        if (event.defaultPrevented) {
            return;
        }
        if (Array.from(pendingInputs).some(function (input) { return input.value.trim() !== ''; })) {
            event.preventDefault();
            attendeeList.closest('details.visit-group').open = true;
            attendeeFeedback.textContent = 'Klicka på Lägg till deltagare innan du sparar protokollet.';
            document.getElementById('add-attendee').focus();
        }
    });
    document.querySelectorAll('input[name^="developer_absent"]').forEach(function (checkbox) {
        const participant = document.getElementById(checkbox.getAttribute('aria-controls'));
        function updateParticipant() {
            participant.hidden = checkbox.checked;
        }
        checkbox.addEventListener('change', updateParticipant);
        updateParticipant();
    });
    projectSelect.addEventListener('change', function () {
        if (projectSelect.value !== '') {
            window.location.href = '?page=visits&project_id=' + encodeURIComponent(projectSelect.value);
            return;
        }
        document.getElementById('visit-selection-hint').hidden = projectSelect.value !== '';
        projectSections.forEach(function (section) {
            section.hidden = section.dataset.visitProject !== projectSelect.value;
            const checkbox = section.querySelector('input[name^="developer_absent"]');
            if (checkbox) {
                checkbox.disabled = section.hidden;
            }
            section.querySelectorAll('.start-notice-condition input, .start-notice-condition textarea').forEach(function (input) {
                input.disabled = section.hidden;
            });
        });
    });
</script>
<?php endif; ?>
<?php if ($authenticated && $page === 'projects'): ?>
<script>
    const startNoticeConditions = document.getElementById('start_notice_conditions');
    const startNoticeConditionsFields = document.getElementById('start-notice-conditions-fields');
    if (startNoticeConditions && startNoticeConditionsFields) {
        function updateStartNoticeConditions() {
            startNoticeConditionsFields.hidden = !startNoticeConditions.checked;
            startNoticeConditions.setAttribute('aria-expanded', String(startNoticeConditions.checked));
        }
        startNoticeConditions.addEventListener('change', updateStartNoticeConditions);
        updateStartNoticeConditions();
    }
</script>
<?php endif; ?>
<footer><div>HRC BYGGPROJEKT <span> / </span> PROJEKTVERKTYG</div><div>Ordning från grund till färdigt projekt.</div></footer>
</body>
</html>
