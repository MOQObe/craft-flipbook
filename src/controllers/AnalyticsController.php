<?php

namespace moqo\flipbook\controllers;

use Craft;
use craft\web\Controller;
use DateTime;
use moqo\flipbook\elements\Flipbook;
use moqo\flipbook\Plugin;
use yii\web\Response;

/**
 * Analytics page in the control panel: detailed statistics from the flipbook service for a period
 * (month, year, last 30 days or custom), for all flipbooks or one.
 */
class AnalyticsController extends Controller
{
    public function beforeAction($action): bool
    {
        if (! parent::beforeAction($action)) {
            return false;
        }
        $user = Craft::$app->getUser();
        if (! $user->checkPermission('flipbook-analytics') && ! $user->checkPermission('flipbook-manage')) {
            $this->requirePermission('flipbook-analytics');
        }

        return true;
    }

    public function actionIndex(): Response
    {
        $filters = $this->filters();
        $report = null;
        $error = null;
        try {
            $report = $this->fetch($filters);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return $this->renderTemplate('flipbook/analytics/_index', [
            'filters' => $filters,
            'report' => $report ? $this->prepare($report, $filters) : null,
            'error' => $error,
            'flipbooks' => $this->localFlipbooks(),
            'years' => range((int) date('Y'), (int) date('Y') - 5),
            'months' => $this->monthOptions(),
        ]);
    }

    /** CSV with the totals per flipbook, the time series and the countries for the chosen period. */
    public function actionExport(): Response
    {
        $filters = $this->filters();
        $r = $this->prepare($this->fetch($filters), $filters);

        $rows = [];
        $rows[] = [Craft::t('flipbook', 'Periode'), $r['range']['from'].' - '.$r['range']['to']];
        $rows[] = [];
        $rows[] = [Craft::t('flipbook', 'Flipbook'), Craft::t('flipbook', 'Weergaven'), Craft::t('flipbook', 'Unieke bezoekers'), Craft::t('flipbook', 'Downloads'), Craft::t('flipbook', 'Interacties'), Craft::t('flipbook', 'Gem. leestijd (s)')];
        foreach ($r['flipbooks'] as $f) {
            $rows[] = [$f['title'], $f['views'], $f['unique_visitors'], $f['downloads'], $f['interactions'], $f['avg_seconds']];
        }
        $rows[] = [];
        $rows[] = [Craft::t('flipbook', 'Datum'), Craft::t('flipbook', 'Weergaven'), Craft::t('flipbook', 'Unieke bezoekers'), Craft::t('flipbook', 'Downloads'), Craft::t('flipbook', 'Interacties')];
        foreach ($r['timeseries'] as $t) {
            $rows[] = [$t['date'], $t['views'], $t['unique_visitors'], $t['downloads'], $t['interactions']];
        }
        $rows[] = [];
        $rows[] = [Craft::t('flipbook', 'Land'), Craft::t('flipbook', 'Weergaven'), Craft::t('flipbook', 'Unieke bezoekers'), Craft::t('flipbook', 'Downloads')];
        foreach ($r['countries'] as $c) {
            $rows[] = [$c['name'], $c['views'], $c['unique_visitors'], $c['downloads']];
        }

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF"); // BOM so Excel reads UTF-8
        foreach ($rows as $row) {
            fputcsv($fh, $row, ';');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return Craft::$app->getResponse()->sendContentAsFile($csv, 'flipbook-analytics-'.$r['range']['from'].'-'.$r['range']['to'].'.csv', ['mimeType' => 'text/csv']);
    }

    private function filters(): array
    {
        $request = Craft::$app->getRequest();
        $period = (string) $request->getQueryParam('period', 'month');
        if (! in_array($period, ['month', 'year', '30d', 'custom'], true)) {
            $period = 'month';
        }
        $month = (string) $request->getQueryParam('month', date('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $year = (int) $request->getQueryParam('year', date('Y'));
        $today = new DateTime('today');

        if ($period === 'year') {
            $from = new DateTime($year.'-01-01');
            $to = new DateTime($year.'-12-31');
        } elseif ($period === '30d') {
            $to = clone $today;
            $from = (clone $today)->modify('-29 days');
        } elseif ($period === 'custom') {
            $from = $this->date($request->getQueryParam('from')) ?: (clone $today)->modify('-29 days');
            $to = $this->date($request->getQueryParam('to')) ?: clone $today;
            if ($from > $to) {
                $tmp = $from;
                $from = $to;
                $to = $tmp;
            }
        } else {
            $from = new DateTime($month.'-01');
            $to = (clone $from)->modify('last day of this month');
        }
        if ($to > $today && $from <= $today) {
            $to = clone $today; // no empty days in the future
        }

        $flipbookId = (int) $request->getQueryParam('flipbook') ?: null;

        return [
            'period' => $period,
            'month' => $month,
            'year' => $year,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'flipbook' => $flipbookId,
        ];
    }

    private function date($value)
    {
        if (is_array($value)) {
            $value = $value['date'] ?? null; // Craft date field posts ['date' => ..., 'timezone' => ...]
        }
        if (! is_string($value) || $value === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'n/j/Y', 'm/d/Y'] as $format) {
            $d = DateTime::createFromFormat('!'.$format, $value);
            if ($d) {
                return $d;
            }
        }

        return null;
    }

    private function fetch(array $filters): array
    {
        $query = ['from' => $filters['from'], 'to' => $filters['to']];
        if ($filters['flipbook']) {
            $flipbook = Flipbook::find()->id($filters['flipbook'])->status(null)->one();
            if (! $flipbook || ! $flipbook->remoteId) {
                throw new \RuntimeException(Craft::t('flipbook', 'Dit flipbook heeft nog geen statistieken.'));
            }
            $query['flipbook'] = $flipbook->remoteId;
        }

        return Plugin::getInstance()->api->analytics($query);
    }

    /** remoteId => local flipbook, for titles and links. */
    private function localFlipbooks(): array
    {
        $out = [];
        foreach (Flipbook::find()->status(null)->orderBy(['title' => SORT_ASC])->all() as $flipbook) {
            if ($flipbook->remoteId) {
                $out[$flipbook->remoteId] = $flipbook;
            }
        }

        return $out;
    }

    private function prepare(array $r, array $filters): array
    {
        $local = $this->localFlipbooks();
        $language = Craft::$app->language;

        foreach ($r['countries'] as $i => $c) {
            $r['countries'][$i]['name'] = $this->countryName($c['code'] ?? null, $language);
            $r['countries'][$i]['flag'] = $this->flag($c['code'] ?? null);
        }
        foreach ($r['flipbooks'] as $i => $f) {
            $element = $local[$f['id']] ?? null;
            $r['flipbooks'][$i]['title'] = $element ? $element->title : $f['title'];
            $r['flipbooks'][$i]['elementId'] = $element ? $element->id : null;
            $r['flipbooks'][$i]['cpEditUrl'] = $element ? $element->getCpEditUrl() : null;
        }
        $r['flipbooks'] = array_values(array_filter($r['flipbooks'], function ($f) {
            return $f['elementId'] !== null; // flipbooks that are not (or no longer) on this site
        }));

        // Change against the previous period of the same length, in percent (null when there is no base).
        $r['delta'] = [];
        foreach ($r['totals'] as $key => $value) {
            $prev = $r['previous'][$key] ?? 0;
            $r['delta'][$key] = $prev ? round(($value - $prev) / $prev * 100) : null;
        }

        // Labels for the time axis.
        $months = $this->monthNames();
        foreach ($r['timeseries'] as $i => $t) {
            if (strlen($t['date']) === 7) {
                $r['timeseries'][$i]['label'] = $months[(int) substr($t['date'], 5, 2)].' '.substr($t['date'], 0, 4);
                $r['timeseries'][$i]['short'] = mb_substr($months[(int) substr($t['date'], 5, 2)], 0, 3);
            } else {
                $d = new DateTime($t['date']);
                $r['timeseries'][$i]['label'] = $d->format('j').' '.$months[(int) $d->format('n')].' '.$d->format('Y');
                $r['timeseries'][$i]['short'] = $d->format('j/n');
            }
        }

        $r['deviceLabels'] = [
            'desktop' => Craft::t('flipbook', 'Computer'),
            'mobile' => Craft::t('flipbook', 'Smartphone'),
            'tablet' => Craft::t('flipbook', 'Tablet'),
        ];
        $r['maxCountry'] = max(array_merge([1], array_column($r['countries'], 'views')));
        $r['maxWeek'] = max(array_merge([1], ...$r['weekdays']));

        return $r;
    }

    private function countryName($code, string $language): string
    {
        if (! $code) {
            return Craft::t('flipbook', 'Onbekend');
        }
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, $language);
            if ($name && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    private function flag($code): string
    {
        if (! $code || ! preg_match('/^[A-Z]{2}$/', $code) || ! function_exists('mb_chr')) {
            return '🏳️';
        }

        return mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }

    private function monthNames(): array
    {
        $names = [1 => 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
        $out = [];
        foreach ($names as $i => $name) {
            $out[$i] = Craft::t('flipbook', $name);
        }

        return $out;
    }

    private function monthOptions(): array
    {
        $names = $this->monthNames();
        $out = [];
        $d = new DateTime('first day of this month');
        for ($i = 0; $i < 36; $i++) {
            $out[] = ['value' => $d->format('Y-m'), 'label' => ucfirst($names[(int) $d->format('n')]).' '.$d->format('Y')];
            $d->modify('-1 month');
        }

        return $out;
    }
}
