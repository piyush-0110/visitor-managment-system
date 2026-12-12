<?php
date_default_timezone_set('Asia/Kolkata');

$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
}

function getVmsPhoneRegions(): array {
    return [
        '+91'  => ['region' => 'IN', 'label' => '+91 (India)',          'digits' => 10, 'sample' => '9876543210'],
        '+974' => ['region' => 'QA', 'label' => '+974 (Qatar)',         'digits' => 8,  'sample' => '33123456'],
        '+1'   => ['region' => 'US', 'label' => '+1 (USA / Canada)',    'digits' => 10, 'sample' => '4155550198'],
        '+44'  => ['region' => 'GB', 'label' => '+44 (United Kingdom)', 'digits' => 10, 'sample' => '7911123456'],
        '+971' => ['region' => 'AE', 'label' => '+971 (UAE)',           'digits' => 9,  'sample' => '501234567'],
        '+966' => ['region' => 'SA', 'label' => '+966 (Saudi Arabia)',  'digits' => 9,  'sample' => '512345678'],
        '+965' => ['region' => 'KW', 'label' => '+965 (Kuwait)',        'digits' => 8,  'sample' => '51234567'],
        '+968' => ['region' => 'OM', 'label' => '+968 (Oman)',          'digits' => 8,  'sample' => '92123456'],
        '+973' => ['region' => 'BH', 'label' => '+973 (Bahrain)',       'digits' => 8,  'sample' => '36123456'],
        '+61'  => ['region' => 'AU', 'label' => '+61 (Australia)',      'digits' => 9,  'sample' => '412345678'],
        '+64'  => ['region' => 'NZ', 'label' => '+64 (New Zealand)',    'digits' => 9,  'sample' => '211234567'],
        '+65'  => ['region' => 'SG', 'label' => '+65 (Singapore)',      'digits' => 8,  'sample' => '81234567'],
        '+60'  => ['region' => 'MY', 'label' => '+60 (Malaysia)',       'digits' => 9,  'sample' => '123456789'],
        '+81'  => ['region' => 'JP', 'label' => '+81 (Japan)',          'digits' => 10, 'sample' => '9012345678'],
        '+82'  => ['region' => 'KR', 'label' => '+82 (South Korea)',    'digits' => 10, 'sample' => '1012345678'],
        '+86'  => ['region' => 'CN', 'label' => '+86 (China)',          'digits' => 11, 'sample' => '13800138000'],
        '+49'  => ['region' => 'DE', 'label' => '+49 (Germany)',        'digits' => 10, 'sample' => '1512345678'],
        '+33'  => ['region' => 'FR', 'label' => '+33 (France)',         'digits' => 9,  'sample' => '612345678'],
        '+39'  => ['region' => 'IT', 'label' => '+39 (Italy)',          'digits' => 10, 'sample' => '3123456789'],
        '+34'  => ['region' => 'ES', 'label' => '+34 (Spain)',          'digits' => 9,  'sample' => '612345678'],
        '+31'  => ['region' => 'NL', 'label' => '+31 (Netherlands)',    'digits' => 9,  'sample' => '612345678'],
        '+41'  => ['region' => 'CH', 'label' => '+41 (Switzerland)',    'digits' => 9,  'sample' => '781234567'],
        '+46'  => ['region' => 'SE', 'label' => '+46 (Sweden)',         'digits' => 9,  'sample' => '701234567'],
        '+7'   => ['region' => 'RU', 'label' => '+7 (Russia)',          'digits' => 10, 'sample' => '9123456789'],
        '+55'  => ['region' => 'BR', 'label' => '+55 (Brazil)',         'digits' => 11, 'sample' => '11987654321'],
        '+52'  => ['region' => 'MX', 'label' => '+52 (Mexico)',         'digits' => 10, 'sample' => '5512345678'],
        '+27'  => ['region' => 'ZA', 'label' => '+27 (South Africa)',   'digits' => 9,  'sample' => '711234567'],
        '+234' => ['region' => 'NG', 'label' => '+234 (Nigeria)',       'digits' => 10, 'sample' => '8021234567'],
        '+254' => ['region' => 'KE', 'label' => '+254 (Kenya)',         'digits' => 9,  'sample' => '712345678'],
        '+20'  => ['region' => 'EG', 'label' => '+20 (Egypt)',          'digits' => 10, 'sample' => '1001234567'],
        '+92'  => ['region' => 'PK', 'label' => '+92 (Pakistan)',       'digits' => 10, 'sample' => '3001234567'],
        '+880' => ['region' => 'BD', 'label' => '+880 (Bangladesh)',    'digits' => 10, 'sample' => '1712345678'],
        '+94'  => ['region' => 'LK', 'label' => '+94 (Sri Lanka)',      'digits' => 9,  'sample' => '712345678'],
        '+977' => ['region' => 'NP', 'label' => '+977 (Nepal)',         'digits' => 10, 'sample' => '9841234567'],
        '+62'  => ['region' => 'ID', 'label' => '+62 (Indonesia)',      'digits' => 10, 'sample' => '8123456789'],
        '+63'  => ['region' => 'PH', 'label' => '+63 (Philippines)',    'digits' => 10, 'sample' => '9171234567'],
        '+66'  => ['region' => 'TH', 'label' => '+66 (Thailand)',       'digits' => 9,  'sample' => '812345678'],
        '+84'  => ['region' => 'VN', 'label' => '+84 (Vietnam)',        'digits' => 9,  'sample' => '912345678'],
        '+90'  => ['region' => 'TR', 'label' => '+90 (Turkey)',         'digits' => 10, 'sample' => '5321234567'],
    ];
}

function validatePhoneWithLibPhoneNumber(string $dialCode, string $rawPhone): array {
    $regions = getVmsPhoneRegions();
    $code = trim($dialCode);

    if (!isset($regions[$code])) {
        return ['valid' => false, 'error' => 'Please select a valid country code.'];
    }

    $meta = $regions[$code];
    $digits = preg_replace('/\D+/', '', $rawPhone);
    $bareCode = ltrim($code, '+');

    if (strlen($digits) > $meta['digits'] && str_starts_with($digits, $bareCode)) {
        $digits = substr($digits, strlen($bareCode));
    }

    if (strlen($digits) !== $meta['digits']) {
        return [
            'valid' => false,
            'error' => "{$meta['label']} requires {$meta['digits']} digits (entered " . strlen($digits) . ")."
        ];
    }

    if (class_exists('\\libphonenumber\\PhoneNumberUtil')) {
        try {
            $phoneUtil = \libphonenumber\PhoneNumberUtil::getInstance();
            $proto = $phoneUtil->parse($digits, $meta['region']);
            if (!$phoneUtil->isValidNumberForRegion($proto, $meta['region'])) {
                return [
                    'valid' => false,
                    'error' => "Invalid mobile number for {$meta['label']} according to libphonenumber."
                ];
            }
            $formatted = $phoneUtil->format($proto, \libphonenumber\PhoneNumberFormat::INTERNATIONAL);
            return [
                'valid' => true,
                'formatted' => $formatted,
                'compact' => $code . $digits,
                'digits' => $digits
            ];
        } catch (\Throwable $e) {
            return [
                'valid' => false,
                'error' => "Could not parse number for {$meta['label']}: " . $e->getMessage()
            ];
        }
    }

    return [
        'valid' => true,
        'formatted' => $code . ' ' . $digits,
        'compact' => $code . $digits,
        'digits' => $digits
    ];
}

function renderPhoneControl(string $selectId, string $inputId, array $regions, string $defaultCode = '+91'): void {
    ?>
    <div class="vms-phone-control" style="display:flex; gap:0.5rem; align-items:stretch;">
        <select id="<?= htmlspecialchars($selectId) ?>" name="country_code" class="vms-code-select" style="width:185px; flex-shrink:0;">
            <?php foreach ($regions as $code => $meta): ?>
                <option value="<?= htmlspecialchars($code) ?>"
                        data-digits="<?= (int)$meta['digits'] ?>"
                        data-sample="<?= htmlspecialchars($meta['sample']) ?>"
                        <?= $code === $defaultCode ? 'selected' : '' ?>>
                    <?= htmlspecialchars($meta['label']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="tel"
               id="<?= htmlspecialchars($inputId) ?>"
               name="phone"
               inputmode="numeric"
               autocomplete="tel-national"
               placeholder="Enter mobile number"
               required
               style="flex:1;">
    </div>
    <?php
}