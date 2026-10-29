<?php
// "Online devices over the last 7 days" line chart, drawn as SVG. Needs $weekly from weekly_online().

$width = 800;
$height = 280;
$left = 48;
$right = 24;
$top = 28;
$bottom = 40;

$known = array_filter(array_column($weekly, 'online'), fn($v) => $v !== null);
$step = max(5, (int) ceil(max($known ?: [0]) * 1.1 / 4 / 5) * 5); // y-axis step, a multiple of 5
$yMax = $step * 4;

$xAt = fn($i) => $left + $i * ($width - $left - $right) / (count($weekly) - 1);
$yAt = fn($v) => $top + ($height - $top - $bottom) * (1 - $v / $yMax);

$points = [];
foreach ($weekly as $i => $day) {
    if ($day['online'] !== null) {
        $points[] = [$xAt($i), $yAt($day['online']), $day];
    }
}

// Smooth curve through the points (Catmull-Rom spline as Bezier curves)
$line = '';
foreach ($points as $i => [$x, $y]) {
    if ($i === 0) {
        $line = sprintf('M%.1f %.1f', $x, $y);
        continue;
    }
    [$x0, $y0] = $points[max($i - 2, 0)];
    [$x1, $y1] = $points[$i - 1];
    [$x3, $y3] = $points[min($i + 1, count($points) - 1)];
    $line .= sprintf(' C%.1f %.1f %.1f %.1f %.1f %.1f',
        $x1 + ($x - $x0) / 6, $y1 + ($y - $y0) / 6,
        $x - ($x3 - $x1) / 6, $y - ($y3 - $y1) / 6,
        $x, $y);
}
$baseline = $yAt(0);
?>
<svg class="chart" viewBox="0 0 <?= $width ?> <?= $height ?>" role="img" aria-label="Online devices over the last 7 days">
    <defs>
        <linearGradient id="chart-fill" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#4a7fef" stop-opacity=".18"/>
            <stop offset="1" stop-color="#4a7fef" stop-opacity="0"/>
        </linearGradient>
    </defs>

    <?php for ($i = 0; $i <= 4; $i++): $value = $step * $i; ?>
        <line class="<?= $i === 0 ? 'axis' : 'grid' ?>" x1="<?= $left ?>" x2="<?= $width - $right ?>" y1="<?= $yAt($value) ?>" y2="<?= $yAt($value) ?>"/>
        <text class="tick" x="<?= $left - 12 ?>" y="<?= $yAt($value) + 4 ?>" text-anchor="end"><?= $value ?></text>
    <?php endfor; ?>

    <?php if ($points): ?>
        <path class="area" d="<?= $line ?> L<?= end($points)[0] ?> <?= $baseline ?> L<?= $points[0][0] ?> <?= $baseline ?> Z"/>
        <path class="line" d="<?= $line ?>"/>
    <?php endif; ?>

    <?php foreach ($points as [$x, $y, $day]): ?>
        <circle class="point" cx="<?= $x ?>" cy="<?= $y ?>" r="5">
            <title><?= e(date('l, M j', strtotime($day['date']))) ?>: <?= $day['online'] ?> online</title>
        </circle>
        <text class="value" x="<?= $x ?>" y="<?= $y - 12 ?>" text-anchor="middle"><?= $day['online'] ?></text>
    <?php endforeach; ?>

    <?php foreach ($weekly as $i => $day): ?>
        <text class="day" x="<?= $xAt($i) ?>" y="<?= $height - 12 ?>" text-anchor="middle"><?= $day['label'] ?></text>
    <?php endforeach; ?>
</svg>
