<?php
/**
 * How a structure node is named and dated.
 *
 * The structure nodes of modules/entities/structure.php carry numbers and timestamps. The components that draw them (structure-item.php, structure-item-large.php) and the headers of the three structural pages turn those into the same words, which is what these functions are for.
 */

require_once(__DIR__ . '/dates.php');

/**
 * The name of an electoral period, a session or an agenda item.
 */
function optvStructureLabel(array $node): string {
    switch ($node['type'] ?? '') {
        case 'electoralPeriod':
            return ($node['number'] ?? '') . '. ' . L::electoralPeriod();
        case 'session':
            return L::session() . ' ' . ($node['number'] ?? '');
        case 'agendaItem':
            return (string) ($node['title'] ?? '');
    }

    return '';
}

/**
 * The day a session or an agenda item took place, or the span of an electoral period. A period that has not ended runs until today.
 */
function optvStructureDateLabel(array $node): string {
    $start = optvFormatDate($node['dateStart'] ?? '', 'd.m.Y');

    if (($node['type'] ?? '') !== 'electoralPeriod' || $start === '') {
        return $start;
    }

    $end = optvFormatDate($node['dateEnd'] ?? '', 'd.m.Y');

    return $start . ' – ' . ($end !== '' ? $end : L::today());
}

/**
 * The time of day a session or an agenda item began and ended: "09:00 – 23:24". An electoral period has none.
 */
function optvStructureTimeLabel(array $node): string {
    if (($node['type'] ?? '') === 'electoralPeriod') {
        return '';
    }

    $start = optvFormatDate($node['dateStart'] ?? '', 'H:i');
    $end = optvFormatDate($node['dateEnd'] ?? '', 'H:i');

    if ($start === '' || $end === '' || $start === $end) {
        return $start;
    }

    return $start . ' – ' . $end;
}
