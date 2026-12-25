<?php

namespace App\Support\Dashboards;

/**
 * The shapes the dashboard widgets draw. One is only built once its data may
 * be seen, so nothing a member may not read ever reaches the browser.
 *
 * Tones: blue, green, amber, violet, rose, slate, teal.
 */
final class Block
{
    /**
     * @return array<string, mixed>
     */
    public static function kpi(string $key, string $label, int|float $value, string $icon, string $tone, ?string $href = null, ?string $note = null, bool $money = false): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value, 'format' => $money ? 'money' : 'number', 'icon' => $icon, 'tone' => $tone, 'href' => $href, 'note' => $note];
    }

    /**
     * Several related figures in one card.
     *
     * @param  list<array<string, mixed>>  $items  as `kpi()` makes them
     * @return array<string, mixed>
     */
    public static function stats(string $title, string $icon, string $tone, array $items, ?string $href = null): array
    {
        return ['type' => 'stats', 'title' => $title, 'icon' => $icon, 'tone' => $tone, 'items' => $items, 'href' => $href];
    }

    /**
     * @return array<string, mixed>
     */
    public static function action(string $key, string $label, string $icon, string $tone, ?string $href = null, ?string $popup = null, ?string $intake = null): array
    {
        return ['key' => $key, 'label' => $label, 'icon' => $icon, 'tone' => $tone, 'href' => $href, 'popup' => $popup, 'intake' => $intake];
    }

    /**
     * @param  list<array<string, mixed>>  $rows  each: id, primary, secondary?, badge?, tone?, value?, money?, href?, popup?, alerts?
     * @return array<string, mixed>
     */
    public static function list(string $id, string $title, string $icon, string $tone, array $rows, string $empty, ?string $href = null, ?int $total = null): array
    {
        return ['id' => $id, 'type' => 'list', 'title' => $title, 'icon' => $icon, 'tone' => $tone, 'rows' => $rows, 'empty' => $empty, 'href' => $href, 'total' => $total];
    }

    /**
     * @param  list<array{key: string, label: string, money?: bool}>  $columns
     * @param  list<array<string, mixed>>  $rows  each: id, cells (column key => value), href?, popup?
     * @return array<string, mixed>
     */
    public static function table(string $id, string $title, string $icon, string $tone, array $columns, array $rows, string $empty, ?string $href = null): array
    {
        return ['id' => $id, 'type' => 'table', 'title' => $title, 'icon' => $icon, 'tone' => $tone, 'columns' => $columns, 'rows' => $rows, 'empty' => $empty, 'href' => $href, 'wide' => true];
    }

    /**
     * Values side by side (a breakdown): each row is drawn with a bar against the largest.
     *
     * @param  list<array{label: string, value: int|float, note?: string|null, href?: string|null, money?: bool}>  $rows
     * @return array<string, mixed>
     */
    public static function bars(string $id, string $title, string $icon, string $tone, array $rows, string $empty, bool $money = false, ?string $href = null): array
    {
        return ['id' => $id, 'type' => 'bars', 'title' => $title, 'icon' => $icon, 'tone' => $tone, 'rows' => $rows, 'empty' => $empty, 'money' => $money, 'href' => $href];
    }

    /**
     * A series over days or months.
     *
     * @param  list<array{key: string, label: string, tone: string}>  $series
     * @param  list<array<string, mixed>>  $points  each: label and one value per series key
     * @return array<string, mixed>
     */
    public static function chart(string $id, string $title, string $icon, string $tone, array $series, array $points, bool $money = false, ?string $note = null): array
    {
        return ['id' => $id, 'type' => 'chart', 'title' => $title, 'icon' => $icon, 'tone' => $tone, 'series' => $series, 'points' => $points, 'money' => $money, 'note' => $note, 'wide' => true];
    }
}
