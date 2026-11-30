<?php

declare(strict_types=1);

function locations_data(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }

    $path = __DIR__ . '/../data/il-ilce-mahalle.json';
    if (!is_file($path)) {
        $data = [];
        return $data;
    }

    $decoded = json_decode((string) file_get_contents($path), true);
    $data = is_array($decoded) ? $decoded : [];
    return $data;
}

function location_iller(): array
{
    $iller = array_keys(locations_data());
    sort($iller, SORT_STRING | SORT_FLAG_CASE);
    return $iller;
}

function location_ilceler(string $il): array
{
    $all = locations_data();
    if (!isset($all[$il]['ilceler']) || !is_array($all[$il]['ilceler'])) {
        return [];
    }
    $ilceler = array_keys($all[$il]['ilceler']);
    sort($ilceler, SORT_STRING | SORT_FLAG_CASE);
    return $ilceler;
}

function location_mahalleler(string $il, string $ilce): array
{
    $all = locations_data();
    $list = $all[$il]['ilceler'][$ilce] ?? null;
    if (!is_array($list)) {
        return [];
    }
    $mahalleler = array_values(array_filter(array_map('strval', $list)));
    sort($mahalleler, SORT_STRING | SORT_FLAG_CASE);
    return $mahalleler;
}

function location_valid(string $il, string $ilce, string $mahalle): bool
{
    if ($il === '' || $ilce === '' || $mahalle === '') {
        return false;
    }
    return in_array($mahalle, location_mahalleler($il, $ilce), true);
}

function format_adres(?string $il, ?string $ilce, ?string $mahalle, ?string $detay = null): string
{
    $parts = array_values(array_filter([
        $detay !== null ? trim($detay) : null,
        $mahalle !== null ? trim($mahalle) : null,
        $ilce !== null ? trim($ilce) : null,
        $il !== null ? trim($il) : null,
    ], static fn($v) => $v !== null && $v !== ''));

    return implode(', ', $parts);
}

/**
 * Özel il / ilçe / mahalle seçici markup.
 *
 * @param list<string> $items
 */
function render_location_picker(
    string $name,
    string $label,
    string $placeholder,
    array $items,
    string $selected = '',
    bool $disabled = false,
    bool $required = true,
    string $idPrefix = ''
): void {
    $safeName = preg_replace('/[^a-z0-9_]+/i', '_', $name) ?: 'field';
    $safePrefix = $idPrefix !== '' ? (preg_replace('/[^a-z0-9_]+/i', '_', $idPrefix) . '_') : '';
    $id = 'loc_' . $safePrefix . $safeName;
    $isSelected = $selected !== '';
    ?>
    <div class="form-group">
        <label id="<?= e($id) ?>_label"><?= e($label) ?></label>
        <div
            class="loc-picker<?= $disabled ? ' is-disabled' : '' ?><?= $isSelected ? ' has-value' : '' ?>"
            data-location="<?= e($name) ?>"
            data-placeholder="<?= e($placeholder) ?>"
            <?= $disabled ? 'data-disabled="1"' : '' ?>
        >
            <input
                type="hidden"
                id="<?= e($id) ?>"
                name="<?= e($name) ?>"
                value="<?= e($selected) ?>"
                <?= $required ? 'required' : '' ?>
                <?= $disabled ? 'disabled' : '' ?>
            >
            <button
                type="button"
                class="loc-picker__trigger"
                aria-haspopup="listbox"
                aria-expanded="false"
                aria-labelledby="<?= e($id) ?>_label"
                <?= $disabled ? 'disabled' : '' ?>
            >
                <span class="loc-picker__value"><?= e($isSelected ? $selected : $placeholder) ?></span>
                <span class="loc-picker__chevron" aria-hidden="true">
                    <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M3 5l4 4 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
            </button>
            <div class="loc-picker__panel" hidden>
                <div class="loc-picker__search-wrap">
                    <svg class="loc-picker__search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <input type="search" class="loc-picker__search" placeholder="Ara..." autocomplete="off" aria-label="<?= e($label) ?> ara">
                </div>
                <ul class="loc-picker__list" role="listbox" aria-labelledby="<?= e($id) ?>_label">
                    <?php if (!$items): ?>
                        <li class="loc-picker__empty">Önce üst seçimi yapın</li>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <li>
                                <button
                                    type="button"
                                    class="loc-picker__option<?= $selected === $item ? ' is-active' : '' ?>"
                                    role="option"
                                    data-value="<?= e($item) ?>"
                                    aria-selected="<?= $selected === $item ? 'true' : 'false' ?>"
                                ><?= e($item) ?></button>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
    <?php
}

