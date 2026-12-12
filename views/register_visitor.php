<?php
require_once '../config/db.php';
require_once '../includes/auth.php';
require_once '../includes/layout.php';
requireLogin();

$countryRules = [
    '+91'  => ['label' => '+91 (India)',          'digits' => 10, 'sample' => '9876543210'],
    '+974' => ['label' => '+974 (Qatar)',         'digits' => 8,  'sample' => '33123456'],
    '+1'   => ['label' => '+1 (USA / Canada)',    'digits' => 10, 'sample' => '4155550198'],
    '+44'  => ['label' => '+44 (United Kingdom)', 'digits' => 10, 'sample' => '7911123456'],
    '+971' => ['label' => '+971 (UAE)',           'digits' => 9,  'sample' => '501234567'],
    '+966' => ['label' => '+966 (Saudi Arabia)',  'digits' => 9,  'sample' => '512345678'],
    '+965' => ['label' => '+965 (Kuwait)',        'digits' => 8,  'sample' => '51234567'],
    '+968' => ['label' => '+968 (Oman)',          'digits' => 8,  'sample' => '92123456'],
    '+973' => ['label' => '+973 (Bahrain)',       'digits' => 8,  'sample' => '36123456'],
    '+61'  => ['label' => '+61 (Australia)',      'digits' => 9,  'sample' => '412345678'],
    '+64'  => ['label' => '+64 (New Zealand)',    'digits' => 9,  'sample' => '211234567'],
    '+65'  => ['label' => '+65 (Singapore)',      'digits' => 8,  'sample' => '81234567'],
    '+60'  => ['label' => '+60 (Malaysia)',       'digits' => 9,  'sample' => '123456789'],
    '+81'  => ['label' => '+81 (Japan)',          'digits' => 10, 'sample' => '9012345678'],
    '+82'  => ['label' => '+82 (South Korea)',    'digits' => 10, 'sample' => '1012345678'],
    '+86'  => ['label' => '+86 (China)',          'digits' => 11, 'sample' => '13800138000'],
    '+49'  => ['label' => '+49 (Germany)',        'digits' => 10, 'sample' => '1512345678'],
    '+33'  => ['label' => '+33 (France)',         'digits' => 9,  'sample' => '612345678'],
    '+39'  => ['label' => '+39 (Italy)',          'digits' => 10, 'sample' => '3123456789'],
    '+34'  => ['label' => '+34 (Spain)',          'digits' => 9,  'sample' => '612345678'],
    '+31'  => ['label' => '+31 (Netherlands)',    'digits' => 9,  'sample' => '612345678'],
    '+41'  => ['label' => '+41 (Switzerland)',    'digits' => 9,  'sample' => '781234567'],
    '+46'  => ['label' => '+46 (Sweden)',         'digits' => 9,  'sample' => '701234567'],
    '+7'   => ['label' => '+7 (Russia)',          'digits' => 10, 'sample' => '9123456789'],
    '+55'  => ['label' => '+55 (Brazil)',         'digits' => 11, 'sample' => '11987654321'],
    '+52'  => ['label' => '+52 (Mexico)',         'digits' => 10, 'sample' => '5512345678'],
    '+27'  => ['label' => '+27 (South Africa)',   'digits' => 9,  'sample' => '711234567'],
    '+234' => ['label' => '+234 (Nigeria)',       'digits' => 10, 'sample' => '8021234567'],
    '+254' => ['label' => '+254 (Kenya)',         'digits' => 9,  'sample' => '712345678'],
    '+20'  => ['label' => '+20 (Egypt)',          'digits' => 10, 'sample' => '1001234567'],
    '+92'  => ['label' => '+92 (Pakistan)',       'digits' => 10, 'sample' => '3001234567'],
    '+880' => ['label' => '+880 (Bangladesh)',    'digits' => 10, 'sample' => '1712345678'],
    '+94'  => ['label' => '+94 (Sri Lanka)',      'digits' => 9,  'sample' => '712345678'],
    '+977' => ['label' => '+977 (Nepal)',         'digits' => 10, 'sample' => '9841234567'],
    '+62'  => ['label' => '+62 (Indonesia)',      'digits' => 10, 'sample' => '8123456789'],
    '+63'  => ['label' => '+63 (Philippines)',    'digits' => 10, 'sample' => '9171234567'],
    '+66'  => ['label' => '+66 (Thailand)',       'digits' => 9,  'sample' => '812345678'],
    '+84'  => ['label' => '+84 (Vietnam)',        'digits' => 9,  'sample' => '912345678'],
    '+90'  => ['label' => '+90 (Turkey)',         'digits' => 10, 'sample' => '5321234567'],
];

$presetOrgs = [
    'Acropolis Institute of Technology & Research',
    'RGPV University',
    'Corporate / Industry Partner',
    'Government / Official Guest',
    'Parent / Guardian',
    'Academic / Guest Faculty',
];
$dbOrgs = $pdo->query("SELECT DISTINCT organization FROM visitors WHERE organization IS NOT NULL AND TRIM(organization) <> '' ORDER BY organization ASC")->fetchAll(PDO::FETCH_COLUMN);
$orgOptions = array_values(array_unique(array_merge($presetOrgs, $dbOrgs)));

$message = '';
$error = '';

$hosts = $pdo->query("SELECT user_id, name, role FROM users ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name           = trim($_POST['name'] ?? '');
    $countryCode    = trim($_POST['country_code'] ?? '+91');
    $rawPhone       = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $orgSelection   = $_POST['organization_select'] ?? '';
    $customOrgName  = trim($_POST['custom_organization'] ?? '');
    $hostSelection  = $_POST['host_id'] ?? '';
    $customHostName = trim($_POST['custom_host_name'] ?? '');
    $purpose        = trim($_POST['purpose'] ?? '');

    $isOtherOrg     = ($orgSelection === 'other');
    $organization   = $isOtherOrg ? $customOrgName : trim($orgSelection);
    $validOrg       = !$isOtherOrg || ($customOrgName !== '');

    $isOtherHost    = ($hostSelection === 'other');
    $hostId         = $isOtherHost ? null : (int)$hostSelection;
    $validHost      = $isOtherHost ? ($customHostName !== '') : ($hostId > 0);
    $expectedDigits = isset($countryRules[$countryCode]) ? (int)$countryRules[$countryCode]['digits'] : 10;

    // Strip leading country dialing code if the user pasted full international digits
    $bareCode = ltrim($countryCode, '+');
    if (strlen($rawPhone) > $expectedDigits && str_starts_with($rawPhone, $bareCode)) {
        $rawPhone = substr($rawPhone, strlen($bareCode));
    }

    if (!isset($countryRules[$countryCode])) {
        $error = "Please select a valid country code.";
    } elseif (strlen($rawPhone) !== $expectedDigits) {
        $error = "Invalid mobile number: {$countryRules[$countryCode]['label']} requires strictly {$expectedDigits} digits (you entered " . strlen($rawPhone) . ").";
    } elseif (!$validOrg) {
        $error = "Please enter a custom organization name when 'Other' is selected.";
    } elseif ($name && $validHost && $purpose) {
        $phone = $countryCode . ' ' . $rawPhone;

        // Check blacklist/existing visitor against formatted ("+974 33123456") and raw ("33123456") numbers
        $stmt = $pdo->prepare("SELECT visitor_id, is_blacklisted FROM visitors WHERE phone = ? OR phone = ?");
        $stmt->execute([$phone, $rawPhone]);
        $existing = $stmt->fetch();

        if ($existing && (int)$existing['is_blacklisted'] === 1) {
            $error = "SECURITY ALERT: This visitor ($phone) is blacklisted and cannot be registered.";
            logAudit($pdo, (int)$_SESSION['user_id'], "Blocked blacklisted visitor attempt: $name ($phone)");
        } else {
            if ($existing) {
                $visitorId = (int)$existing['visitor_id'];
                if ($organization !== '') {
                    $updVis = $pdo->prepare("UPDATE visitors SET name = ?, phone = ?, organization = ? WHERE visitor_id = ?");
                    $updVis->execute([$name, $phone, $organization, $visitorId]);
                }
            } else {
                $insVis = $pdo->prepare("INSERT INTO visitors (name, phone, email, organization) VALUES (?, ?, ?, ?)");
                $insVis->execute([$name, $phone, $email, $organization]);
                $visitorId = (int)$pdo->lastInsertId();
            }

            $insVisit = $pdo->prepare("
                INSERT INTO visits (visitor_id, host_id, custom_host_name, purpose, status)
                VALUES (?, ?, ?, ?, 'pending')
            ");
            $insVisit->execute([
                $visitorId,
                $hostId,
                $isOtherHost ? $customHostName : null,
                $purpose
            ]);
            $visitId = (int)$pdo->lastInsertId();

            if (!$isOtherHost && $hostId) {
                $orgSuffix = $organization !== '' ? " ($organization)" : "";
                $notifMsg = "New visitor $name$orgSuffix [$phone] is waiting at reception. Purpose: $purpose (Visit #$visitId)";
                $insNotif = $pdo->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
                $insNotif->execute([$hostId, $notifMsg]);
            }

            $hostLogLabel = $isOtherHost ? "Custom Host: $customHostName" : "Host ID #$hostId";
            logAudit($pdo, (int)$_SESSION['user_id'], "Registered visitor #$visitorId ($name) for Visit #$visitId ($hostLogLabel)");
            $message = "Visitor registered successfully! Visit ID #$visitId is awaiting gate approval.";
        }
    } else {
        $error = "Please fill in all required fields, including the host name if 'Other' is selected.";
    }
}

renderPageStart('Register Visitor');
?>

<style>
    .vms-reg-card {
        max-width: 820px;
        margin: 0 auto;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
    }
    .vms-reg-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.75rem;
        padding-bottom: 1rem;
        border-bottom: 1px solid #e2e8f0;
        margin-bottom: 1.35rem;
    }
    .vms-reg-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1rem 1.15rem;
    }
    .vms-reg-grid .full-span {
        grid-column: 1 / -1;
    }
    .vms-phone-row {
        display: flex;
        gap: 0.5rem;
        align-items: stretch;
    }
    .vms-phone-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 0.35rem;
        font-size: 0.78rem;
    }
    .vms-digit-pill {
        font-weight: 600;
        padding: 0.1rem 0.5rem;
        border-radius: 999px;
        background: #eff6ff;
        color: #1d4ed8;
    }
    .vms-custom-box {
        margin-top: 0.55rem;
        padding: 0.7rem 0.8rem;
        border-radius: 8px;
        background: #f8fafc;
        border: 1px dashed #94a3b8;
    }
    @media (max-width: 680px) {
        .vms-reg-grid {
            grid-template-columns: 1fr;
        }
        .vms-phone-row {
            flex-direction: column;
        }
    }
</style>

<div class="card vms-reg-card">
    <div class="vms-reg-header">
        <div>
            <h2 style="font-size: 1.2rem; margin-bottom: 0.2rem;">Visitor Registration</h2>
            <p style="color: var(--muted); font-size: 0.88rem; margin: 0;">Fill in visitor details to create an entry request and notify the associated host.</p>
        </div>
        <span style="font-size: 0.78rem; font-weight: 600; color: #1d4ed8; background: #eff6ff; padding: 0.35rem 0.7rem; border-radius: 999px;">
            Gate Check-In Queue
        </span>
    </div>

    <?php if ($error): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="alert-success">
            <?= htmlspecialchars($message) ?> — <a href="/views/manage_visits.php" style="color: inherit; text-decoration: underline;"><strong>Go to Gate Approvals</strong></a>
        </div>
    <?php endif; ?>

    <form id="visitorForm" method="POST" action="" novalidate>
        <div class="vms-reg-grid">
            <div class="form-group">
                <label for="name">Full Name *</label>
                <input type="text" id="name" name="name" placeholder="Enter visitor full name" required>
            </div>

            <div class="form-group">
                <label for="phone">Phone Number *</label>
                <div class="vms-phone-row">
                    <select id="reg_country_code" name="country_code" style="width: 185px; flex-shrink: 0;">
                        <?php foreach ($countryRules as $code => $meta): ?>
                            <option value="<?= htmlspecialchars($code) ?>"
                                    data-digits="<?= (int)$meta['digits'] ?>"
                                    data-sample="<?= htmlspecialchars($meta['sample']) ?>"
                                    <?= $code === '+91' ? 'selected' : '' ?>>
                                <?= htmlspecialchars($meta['label']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="tel" id="phone" name="phone" inputmode="numeric"
                           autocomplete="tel-national"
                           placeholder="e.g., 9876543210 (10 digits)" required
                           style="flex: 1;">
                </div>
                <div class="vms-phone-meta">
                    <small id="reg_phone_hint" style="color: var(--muted);">Requires strictly 10 digits for +91 (India)</small>
                    <span id="reg_digit_counter" class="vms-digit-pill">0 / 10 digits</span>
                </div>
            </div>

            <div class="form-group">
                <label for="organizationSelect">Organization / Institution</label>
                <select id="organizationSelect" name="organization_select">
                    <option value="">-- Select Organization --</option>
                    <?php foreach ($orgOptions as $org): ?>
                        <option value="<?= htmlspecialchars($org) ?>"><?= htmlspecialchars($org) ?></option>
                    <?php endforeach; ?>
                    <option value="other">Other (Enter Custom Organization)</option>
                </select>
                <div id="customOrgGroup" class="vms-custom-box" style="display: none;">
                    <label for="customOrganization" style="font-size: 0.82rem; margin-bottom: 0.3rem; display: block;">Custom Organization Name *</label>
                    <input type="text" id="customOrganization" name="custom_organization" placeholder="Enter company, college, or organization name">
                </div>
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" placeholder="visitor@example.com">
            </div>

            <div class="form-group">
                <label for="host_id">Whom to Meet? (Host) *</label>
                <select id="host_id" name="host_id" required>
                    <option value="">-- Select Host --</option>
                    <?php foreach ($hosts as $h): ?>
                        <option value="<?= $h['user_id'] ?>">
                            <?= htmlspecialchars($h['name']) ?> (<?= ucfirst($h['role']) ?>)
                        </option>
                    <?php endforeach; ?>
                    <option value="other">Other (Enter Name Manually)</option>
                </select>
                <div id="customHostGroup" class="vms-custom-box" style="display: none;">
                    <label for="custom_host_name" style="font-size: 0.82rem; margin-bottom: 0.3rem; display: block;">Name of Person to Meet *</label>
                    <input type="text" id="custom_host_name" name="custom_host_name" placeholder="Enter host name &amp; department">
                </div>
            </div>

            <div class="form-group">
                <label for="purpose">Purpose of Visit *</label>
                <input type="text" id="purpose" name="purpose" placeholder="e.g., Faculty Meeting / Project Viva" required>
            </div>

            <div class="form-group full-span" style="margin-bottom: 0; margin-top: 0.25rem;">
                <button type="submit" class="btn">Register Visitor</button>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const hostSelect = document.getElementById("host_id");
    const customHostGroup = document.getElementById("customHostGroup");
    const customHostInput = document.getElementById("custom_host_name");

    hostSelect.addEventListener("change", () => {
        if (hostSelect.value === "other") {
            customHostGroup.style.display = "block";
            customHostInput.required = true;
            customHostInput.focus();
        } else {
            customHostGroup.style.display = "none";
            customHostInput.required = false;
            customHostInput.value = "";
        }
    });

    const orgSelect = document.getElementById("organizationSelect");
    const customOrgGroup = document.getElementById("customOrgGroup");
    const customOrgInput = document.getElementById("customOrganization");

    orgSelect.addEventListener("change", () => {
        if (orgSelect.value === "other") {
            customOrgGroup.style.display = "block";
            customOrgInput.required = true;
            customOrgInput.focus();
        } else {
            customOrgGroup.style.display = "none";
            customOrgInput.required = false;
            customOrgInput.value = "";
        }
    });

    const regCountrySelect = document.getElementById("reg_country_code");
    const regPhoneInput    = document.getElementById("phone");
    const regPhoneHint     = document.getElementById("reg_phone_hint");
    const regDigitCounter  = document.getElementById("reg_digit_counter");
    const visitorForm      = document.getElementById("visitorForm");

    function getCountryDigitRule() {
        const opt = regCountrySelect.options[regCountrySelect.selectedIndex];
        const code = regCountrySelect.value;
        const label = opt ? opt.textContent.trim() : code;
        // Explicit fallback guard: +974 = 8 digits, +91 = 10 digits
        const rawAttr = opt ? opt.getAttribute("data-digits") : null;
        const parsed = rawAttr ? parseInt(rawAttr, 10) : NaN;
        const digits = Number.isFinite(parsed) && parsed > 0
            ? parsed
            : (code === "+974" ? 8 : 10);
        const sample = opt ? (opt.getAttribute("data-sample") || "") : "";
        return { code, label, digits, sample };
    }

    function syncPhoneInputToCountry(showMismatchWarning = false) {
        const rule = getCountryDigitRule();
        regPhoneInput.maxLength = rule.digits;
        regPhoneInput.minLength = rule.digits;
        regPhoneInput.setAttribute("maxlength", String(rule.digits));
        regPhoneInput.setAttribute("minlength", String(rule.digits));
        regPhoneInput.setAttribute("pattern", `[0-9]{${rule.digits}}`);
        regPhoneInput.placeholder = rule.sample
            ? `e.g., ${rule.sample} (${rule.digits} digits)`
            : `${rule.digits}-digit number`;

        const cleaned = regPhoneInput.value.replace(/[^0-9]/g, "").slice(0, rule.digits);
        if (regPhoneInput.value !== cleaned) {
            regPhoneInput.value = cleaned;
        }

        const isExact = (cleaned.length === rule.digits);
        regDigitCounter.textContent = `${cleaned.length} / ${rule.digits} digits`;
        regDigitCounter.style.background = isExact ? "#dcfce7" : "#eff6ff";
        regDigitCounter.style.color = isExact ? "#15803d" : "#1d4ed8";

        if (showMismatchWarning && !isExact) {
            regPhoneHint.textContent = `${rule.label} requires strictly ${rule.digits} digits (currently ${cleaned.length}).`;
            regPhoneHint.style.color = "#b91c1c";
        } else {
            regPhoneHint.textContent = `Requires strictly ${rule.digits} digits for ${rule.label}`;
            regPhoneHint.style.color = isExact ? "#15803d" : "var(--muted)";
        }
        return isExact;
    }

    regCountrySelect.addEventListener("change", () => syncPhoneInputToCountry(false));
    regPhoneInput.addEventListener("input", () => syncPhoneInputToCountry(false));
    regPhoneInput.addEventListener("paste", () => setTimeout(() => syncPhoneInputToCountry(false), 0));

    if (visitorForm) {
        visitorForm.addEventListener("submit", (e) => {
            const phoneOk = syncPhoneInputToCountry(true);
            if (!phoneOk) {
                e.preventDefault();
                e.stopImmediatePropagation();
                regPhoneInput.focus();
                return;
            }
            if (!visitorForm.checkValidity()) {
                e.preventDefault();
                visitorForm.reportValidity();
            }
        }, true);
    }

    syncPhoneInputToCountry(false);
})();
</script>

<?php renderPageEnd(); ?>