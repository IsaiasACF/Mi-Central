<?php
declare(strict_types=1);

use App\Support\View;

$summary = is_array($summary ?? null) ? $summary : ['meta' => [], 'sections' => []];
$meta = is_array($summary['meta'] ?? null) ? $summary['meta'] : [];
$sections = is_array($summary['sections'] ?? null) ? $summary['sections'] : [];
$heroDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($meta['date_iso'] ?? ''));
$heroWeekdays = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
$heroMonths = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
?>
<section class="dashboard-hero" aria-labelledby="page-title">
    <?php if ($heroDate instanceof DateTimeImmutable): ?>
        <time class="dashboard-date" datetime="<?= View::escape($heroDate->format('Y-m-d')) ?>" aria-label="<?= View::escape($meta['date_label'] ?? '') ?>">
            <span class="dashboard-date__day" aria-hidden="true"><?= View::escape($heroDate->format('j')) ?></span>
            <span class="dashboard-date__weekday" aria-hidden="true"><?= View::escape($heroWeekdays[(int) $heroDate->format('N')] ?? '') ?></span>
            <span class="dashboard-date__month" aria-hidden="true"><?= View::escape(($heroMonths[(int) $heroDate->format('n')] ?? '') . ' ' . $heroDate->format('Y')) ?></span>
        </time>
    <?php else: ?>
        <time class="dashboard-date" datetime="<?= View::escape($meta['date_iso'] ?? '') ?>">
            <?= View::escape($meta['date_label'] ?? '') ?>
        </time>
    <?php endif; ?>
    <div>
        <p class="eyebrow"><?= View::escape($meta['context'] ?? 'Resumen de hoy') ?></p>
        <h1 id="page-title">Hola, <?= View::escape($username ?? '') ?></h1>
        <p class="dashboard-hero__text">Lo que tienes hoy, lo que viene y lo que queda por ordenar.</p>
    </div>
</section>

<section class="dashboard-grid dashboard-grid--home" aria-label="Dashboard de inicio">
    <?php foreach ($sections as $section): ?>
        <?php
        if (($section['key'] ?? '') === 'inbox') {
            View::render('components/inbox-quick-capture', [
                'section' => $section,
            ]);
            continue;
        }

        $items = is_array($section['items'] ?? null) ? $section['items'] : [];
        $count = (int) ($section['count'] ?? 0);

        View::render('components/widget', [
            'modifier' => $section['modifier'] ?? '',
            'eyebrow' => $section['eyebrow'] ?? '',
            'title' => $section['title'] ?? '',
            'content' => $section['description'] ?? '',
            'items' => $items,
            'emptyState' => $count === 0 ? ($section['empty_state'] ?? '') : null,
            'link' => $section['link'] ?? null,
        ]);
        ?>
    <?php endforeach; ?>
</section>
