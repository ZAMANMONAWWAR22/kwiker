<?php
require_once '../../config/auth.php';
requireSeeker();
require_once '../../config/db.php';

if (empty($_SESSION['booking']['service_id'])) {
    header('Location: /kwiker/seeker/book/step2-issue.php');
    exit;
}

// POST: save date + slot → step4
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = trim($_POST['selected_date'] ?? '');
    $slot = trim($_POST['time_slot']     ?? '');

    if (!$date || !$slot) {
        $error = 'Please select a date and time slot.';
    } elseif (strtotime($date) < strtotime(date('Y-m-d'))) {
        $error = 'Please select a future date.';
    } else {
        $_SESSION['booking']['date']      = $date;
        $_SESSION['booking']['time_slot'] = $slot;
        header('Location: /kwiker/seeker/book/step4-technicians.php');
        exit;
    }
}

$timeSlots = [
    '09:00–11:00' => '9:00 AM – 11:00 AM',
    '11:00–13:00' => '11:00 AM – 1:00 PM',
    '13:00–15:00' => '1:00 PM – 3:00 PM',
    '15:00–17:00' => '3:00 PM – 5:00 PM',
    '17:00–19:00' => '5:00 PM – 7:00 PM',
];

$selectedDate = $_SESSION['booking']['date'] ?? date('Y-m-d', strtotime('+1 day'));
$selectedSlot = $_SESSION['booking']['time_slot'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Select Date &amp; Time – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/book/step2-issue.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;">Select Date &amp; Time</div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<!-- Step Indicator -->
<div class="step-indicator">
    <div class="step done"><div class="step-circle"><i class="fa-solid fa-check"></i></div><div class="step-label">Service</div></div>
    <div class="step active"><div class="step-circle">2</div><div class="step-label">Date &amp; Time</div></div>
    <div class="step"><div class="step-circle">3</div><div class="step-label">Technician</div></div>
    <div class="step"><div class="step-circle">4</div><div class="step-label">Confirm</div></div>
</div>

<form method="POST" id="step3Form">
<input type="hidden" name="selected_date" id="selectedDateInput" value="<?= htmlspecialchars($selectedDate) ?>">
<input type="hidden" name="time_slot"     id="selectedSlotInput" value="<?= htmlspecialchars($selectedSlot) ?>">

<div class="page-content" style="padding-bottom:120px;">

    <?php if (!empty($error)): ?>
    <div style="background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px 14px;font-size:13px;font-weight:600;margin-bottom:16px;display:flex;gap:8px;align-items:center;">
        <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <!-- Calendar -->
    <div class="card" style="margin-bottom:20px;">
        <div class="calendar-header">
            <button type="button" class="cal-nav" id="prevMonth"><i class="fa-solid fa-chevron-left"></i></button>
            <span class="calendar-month" id="calMonthLabel"></span>
            <button type="button" class="cal-nav" id="nextMonth"><i class="fa-solid fa-chevron-right"></i></button>
        </div>

        <div class="calendar-grid" id="calDayLabels">
            <?php foreach (['Su','Mo','Tu','We','Th','Fr','Sa'] as $d): ?>
            <div class="cal-day-label"><?= $d ?></div>
            <?php endforeach; ?>
        </div>

        <div class="calendar-grid" id="calDays"></div>
    </div>

    <!-- Time Slots -->
    <p style="font-size:13.5px;font-weight:700;color:var(--text);margin-bottom:12px;">Select Time Slot</p>

    <div class="time-slots">
        <?php foreach ($timeSlots as $val => $label): ?>
        <div class="time-slot <?= $selectedSlot===$val?'selected':'' ?>" onclick="selectSlot(this, '<?= $val ?>')">
            <div class="time-slot-time"><?= explode(' – ', $label)[0] ?></div>
            <div class="time-slot-label"><?= $label ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Selected summary -->
    <div id="selectionSummary" style="margin-top:16px;background:var(--primary-light);border-radius:10px;padding:12px 14px;display:none;">
        <div style="font-size:13px;font-weight:600;color:var(--primary);">
            <i class="fa-regular fa-calendar-check" style="margin-right:6px;"></i>
            <span id="summaryText"></span>
        </div>
    </div>

</div>

<!-- Sticky Continue Button -->
<div style="position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;padding:16px 20px;background:white;border-top:1px solid var(--border);z-index:100;">
    <button type="submit" class="btn-primary" id="continueBtn">
        <i class="fa-solid fa-arrow-right"></i> Continue
    </button>
</div>
</form>

<script>
const today     = new Date();
today.setHours(0,0,0,0);
const tomorrow  = new Date(today); tomorrow.setDate(today.getDate()+1);

let viewYear  = tomorrow.getFullYear();
let viewMonth = tomorrow.getMonth();

const MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];

let selectedDate = '<?= $selectedDate ?>';
let selectedSlot = '<?= htmlspecialchars($selectedSlot, ENT_QUOTES) ?>';

function pad(n){ return String(n).padStart(2,'0'); }

function renderCalendar() {
    document.getElementById('calMonthLabel').textContent = MONTHS[viewMonth] + ' ' + viewYear;

    const grid = document.getElementById('calDays');
    grid.innerHTML = '';

    const first = new Date(viewYear, viewMonth, 1).getDay();
    const days  = new Date(viewYear, viewMonth+1, 0).getDate();

    // Empty cells before first day
    for (let i=0; i<first; i++) {
        const el = document.createElement('div');
        el.className = 'cal-day other-month';
        grid.appendChild(el);
    }

    for (let d=1; d<=days; d++) {
        const date = new Date(viewYear, viewMonth, d);
        date.setHours(0,0,0,0);
        const iso  = viewYear+'-'+pad(viewMonth+1)+'-'+pad(d);
        const el   = document.createElement('div');
        el.className = 'cal-day';
        el.textContent = d;

        if (date < today)       { el.classList.add('disabled'); }
        else if (date.toDateString()===today.toDateString()) { el.classList.add('today'); }

        if (iso === selectedDate) el.classList.add('selected');

        el.onclick = function() {
            if (el.classList.contains('disabled')) return;
            document.querySelectorAll('.cal-day').forEach(x=>x.classList.remove('selected'));
            el.classList.add('selected');
            selectedDate = iso;
            document.getElementById('selectedDateInput').value = iso;
            updateSummary();
        };
        grid.appendChild(el);
    }
}

function selectSlot(el, val) {
    document.querySelectorAll('.time-slot').forEach(s => s.classList.remove('selected'));
    el.classList.add('selected');
    selectedSlot = val;
    document.getElementById('selectedSlotInput').value = val;
    updateSummary();
}

function updateSummary() {
    if (selectedDate && selectedSlot) {
        const d = new Date(selectedDate+'T00:00:00');
        const opts = { weekday:'short', day:'numeric', month:'short' };
        const slotMap = <?= json_encode(array_combine(array_keys($timeSlots), array_values($timeSlots))) ?>;
        document.getElementById('summaryText').textContent = d.toLocaleDateString('en-IN', opts) + ' · ' + (slotMap[selectedSlot]||selectedSlot);
        document.getElementById('selectionSummary').style.display = 'block';
    }
}

document.getElementById('prevMonth').onclick = function() {
    viewMonth--; if(viewMonth<0){viewMonth=11;viewYear--;} renderCalendar();
};
document.getElementById('nextMonth').onclick = function() {
    viewMonth++; if(viewMonth>11){viewMonth=0;viewYear++;} renderCalendar();
};

// Init: navigate to selected date's month
if (selectedDate) {
    const parts = selectedDate.split('-');
    viewYear  = parseInt(parts[0]);
    viewMonth = parseInt(parts[1])-1;
}

renderCalendar();
updateSummary();
</script>
</body>
</html>
