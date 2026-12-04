<?php

namespace App\Crs\Imports;

use App\Crs\Enums\ProjectStatus;
use App\Crs\Enums\ProjectSubPhase;
use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\BeneficiaryType;
use App\Crs\Models\Category;
use App\Crs\Models\DonationCategory;
use App\Crs\Models\Goal;
use App\Crs\Models\Partner;
use App\Crs\Support\ProgramFormChoices;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\StringHelper;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

class ProgramWorkbookChoices
{
    public const FIELDS = [
        'country' => 'Country', 'donate_type' => 'Donation Type', 'office' => 'Office', 'region' => 'Region',
        'state' => 'State', 'partner' => 'Partner', 'objection' => 'Objection',
        'category_id' => 'Main Category', 'sub_category_id' => 'Sub Category', 'child_category_id' => 'Child Category',
        'project_type' => 'Project Type', 'program_duration' => 'Project Duration', 'program_for' => 'Project For',
        'donation_category_id' => 'Donation Category', 'donation_sub_category_id' => 'Donation Sub Category',
        'sustainability' => 'Sustainability',
    ];

    public const MULTIPLE = [
        'city_new' => 'Cities', 'donation_child_category_id' => 'Donation Child Categories',
        'goals' => 'SDG Goals', 'beneficiaryTypes' => 'Beneficiary Types',
    ];

    public const BOOLEAN_FIELDS = [
        'proposal' => 'Proposal', 'mou_fa' => 'Signed MOU or FA',
        'report' => 'Completion Report', 'interim_report' => 'Interim Report',
    ];

    public const PARENTS = [
        'state' => 'country', 'city_new' => 'country', 'sub_phase' => 'status',
        'sub_category_id' => 'category_id', 'child_category_id' => 'sub_category_id',
        'donation_sub_category_id' => 'donation_category_id',
        'donation_child_category_id' => 'donation_sub_category_id',
    ];

    private const CLEAR_LABEL = '— None —';
    private const CLEARABLE = ['state', 'office', 'region', 'partner', 'sub_category_id', 'child_category_id',
        'donation_sub_category_id', 'program_for'];

    private array $simple = [];
    private array $dependent = [];
    private array $ranges = [];
    private array $lookupColumns = [];
    private array $lookupNames = [];
    private int $listColumn = 1;

    public function __construct()
    {
        $this->simple = [
            'country' => $this->names(CountryHelper::country()),
            'status' => ProjectStatus::selectableOptions(),
            'partner' => $this->names(Partner::withoutGlobalScopes()->orderBy('name')->pluck('name', 'id')->all()),
            'goals' => $this->names(Goal::query()->orderBy('name')->pluck('name', 'id')->all()),
            'beneficiaryTypes' => $this->names(BeneficiaryType::query()->orderBy('name')->pluck('name', 'id')->all()),
            'objection' => ['0' => 'No Objections', '1' => 'Objection'],
            'nationality_code' => $this->names(CountryHelper::nationalities()),
        ];
        foreach (['donate_type', 'office', 'region', 'project_type', 'program_duration', 'program_for', 'sustainability'] as $field) {
            $this->simple[$field] = ProgramFormChoices::for($field);
        }
        foreach (self::BOOLEAN_FIELDS as $field => $label) {
            $this->simple[$field] = ['0' => 'No', '1' => 'Yes'];
        }
        foreach ($this->simple['status'] as $phase => $label) {
            $this->dependent['sub_phase'][$phase] = ProjectSubPhase::optionsFor($phase);
        }
        $this->categories(Category::class, 'category_id', 'sub_category_id', 'child_category_id');
        $this->categories(DonationCategory::class, 'donation_category_id', 'donation_sub_category_id', 'donation_child_category_id');
    }

    public function options(string $field, ?string $parent = null): array
    {
        if ($field === 'state' && $parent !== null) {
            return $this->dependent[$field][$parent] ??= CountryHelper::states($parent);
        }
        if ($field === 'city_new' && $parent !== null) {
            return $this->dependent[$field][$parent] ??= CountryHelper::cities($parent);
        }

        return $this->simple[$field] ?? $this->dependent[$field][$parent] ?? [];
    }

    public function display(string $field, ?string $value, ?string $parent = null): ?string
    {
        if ($value === null || in_array($field, ['state', 'city_new'], true)) {
            return $value;
        }

        return $this->options($field, $parent)[$value] ?? $value;
    }

    public function parse(string $field, string $label, ?string $parent = null): ?string
    {
        if ($label === self::CLEAR_LABEL && in_array($field, self::CLEARABLE, true)) {
            return null;
        }
        $options = $this->options($field, $parent);
        foreach (array_keys($options) as $key) {
            if (strcasecmp($label, (string) $key) === 0) {
                return (string) $key;
            }
        }
        foreach ($options as $key => $value) {
            if (strcasecmp($label, $value) === 0) {
                return (string) $key;
            }
        }

        throw new RuntimeException((self::FIELDS[$field] ?? self::MULTIPLE[$field] ?? $field) . " has an invalid selection: {$label}.");
    }

    public function cacheScope(): string
    {
        return hash('sha256', serialize([tenant('id'), DB::connection()->getDatabaseName()]));
    }

    public function templateRevision(): string
    {
        return $this->catalogRevision(
            Schema::hasTable('country_states'),
            Schema::hasTable('country_cities'),
            ['state' => [], 'city_new' => []],
        );
    }

    private function catalogRevision(bool $hasStates, bool $hasCities, array $fallback): string
    {
        return hash('sha256', serialize([
            $this->simple, array_diff_key($this->dependent, ['state' => true, 'city_new' => true]),
            Cache::get('program_workbook_geo_revision'), $hasStates, $hasCities, $fallback,
        ]));
    }

    public function prepare(Spreadsheet $workbook, array $countryCodes): string
    {
        $lists = $workbook->createSheet()->setTitle('Dropdown Lists');
        $countries = array_values(array_unique(array_filter($countryCodes)));
        sort($countries, SORT_STRING);
        $hasStates = Schema::hasTable('country_states');
        $hasCities = Schema::hasTable('country_cities');
        $fallback = [
            'state' => $this->missingCountries($countries, 'country_states', $hasStates),
            'city_new' => $this->missingCountries($countries, 'country_cities', $hasCities),
        ];
        foreach ($fallback as $field => $codes) {
            $fallback[$field] = array_values(array_filter($codes, fn (string $code): bool => $this->options($field, $code) !== []));
        }
        $key = 'program-dropdown-worksheet:v1:' . $this->cacheScope();
        $signature = $this->catalogRevision($hasStates, $hasCities, $fallback);
        // Keep the large worksheet on the local filesystem, without putting it into the shared cache database.
        $cache = Cache::store(config('cache.default') === 'array' ? 'array' : 'file');
        $catalog = $cache->get($key);
        if (($catalog['signature'] ?? null) !== $signature) {
            $catalog = ['signature' => $signature] + $this->buildCatalog($hasStates, $hasCities, $fallback);
            $cache->put($key, $catalog, now()->addHours(12));
        }
        $this->ranges = $catalog['ranges'];
        foreach ($catalog['names'] as $name => $range) {
            $workbook->addNamedRange(new NamedRange($name, $lists, $range));
        }

        return $catalog['xml'];
    }

    private function missingCountries(array $countries, string $table, bool $exists): array
    {
        if (!$exists || !$countries) {
            return $countries;
        }

        return array_values(array_diff($countries, DB::table($table)
            ->whereIn('country_code', $countries)->distinct()->pluck('country_code')->all()));
    }

    private function buildCatalog(bool $hasStates, bool $hasCities, array $fallback): array
    {
        $this->addList('choice_blank', ['']);
        $this->addList('choice_clear', [self::CLEAR_LABEL]);
        if ($hasStates) {
            foreach (DB::table('country_states')->orderBy('name')->cursor() as $row) {
                $this->dependent['state'][$row->country_code][$row->name] = $row->name;
            }
        }
        if ($hasCities) {
            foreach (DB::table('country_cities')->select('country_code', 'name')->distinct()->orderBy('name')->cursor() as $row) {
                $this->dependent['city_new'][$row->country_code][$row->name] = $row->name;
            }
        }
        foreach ($fallback as $field => $codes) {
            foreach ($codes as $code) {
                $this->options($field, $code);
            }
        }
        foreach ($this->simple as $field => $options) {
            $this->ranges[$field] = $this->addList('choice_' . strtolower($field), $this->dropdownLabels($field, $options));
        }
        foreach (self::PARENTS as $field => $parent) {
            $mapColumn = $this->listColumn;
            $this->listColumn += 2;
            $row = 1;
            foreach ($this->dependent[$field] ?? [] as $key => $options) {
                $label = $this->display($parent, (string) $key, $this->categoryParent[$key][$parent] ?? null);
                if ($label === null || !$options) {
                    continue;
                }
                $range = $this->addList('choice_' . strtolower($field) . '_' . $row++, $this->dropdownLabels($field, $options));
                $this->lookupColumns[$mapColumn][] = $label;
                $this->lookupColumns[$mapColumn + 1][] = $range;
            }
            $first = Coordinate::stringFromColumnIndex($mapColumn);
            $last = Coordinate::stringFromColumnIndex($mapColumn + 1);
            $name = 'lookup_' . strtolower($field);
            $this->lookupNames[$name] = sprintf('$%s$1:$%s$%d', $first, $last, max(1, $row - 1));
            $this->ranges[$field] = $name;
        }

        $xml = $this->worksheetXml();
        $this->lookupColumns = [];
        unset($this->dependent['state'], $this->dependent['city_new']);

        return ['xml' => $xml, 'ranges' => $this->ranges, 'names' => $this->lookupNames];
    }

    private function worksheetXml(): string
    {
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElementNS(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('sheetData');

        ksort($this->lookupColumns);
        $active = [];
        foreach ($this->lookupColumns as $column => $values) {
            if ($values) {
                $active[Coordinate::stringFromColumnIndex($column)] = $values;
            }
        }
        for ($offset = 0; $active; $offset++) {
            $row = $offset + 1;
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $row);
            foreach ($active as $letter => $values) {
                $xml->startElement('c');
                $xml->writeAttribute('r', $letter . $row);
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(StringHelper::controlCharacterPHP2OOXML($values[$offset]));
                $xml->endElement();
                $xml->endElement();
                $xml->endElement();
                if (!isset($values[$offset + 1])) {
                    unset($active[$letter]);
                }
            }
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endElement();

        return $xml->outputMemory();
    }

    public function dropdown(Worksheet $sheet, string $field, string $column, int $start, int $end, ?string $parentCell = null): void
    {
        $formula = $this->ranges[$field] ?? 'choice_blank';
        if ($parentCell !== null) {
            $fallback = in_array($field, self::CLEARABLE, true) ? 'choice_clear' : 'choice_blank';
            $formula = 'INDIRECT(IFERROR(VLOOKUP(' . $parentCell . ',' . $formula . ',2,FALSE),"' . $fallback . '"))';
        }
        $sheet->getDataValidation($column . $start)
            ->setSqref($column . $start . ':' . $column . $end)
            ->setType(DataValidation::TYPE_LIST)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage($field !== 'city_new')
            ->setError('Choose a value from the dropdown list.')
            ->setFormula1($formula);
    }

    private function dropdownLabels(string $field, array $options): array
    {
        return in_array($field, self::CLEARABLE, true)
            ? [self::CLEAR_LABEL, ...array_values($options)]
            : array_values($options);
    }

    private array $categoryParent = [];

    private function categories(string $model, string $root, string $sub, string $child): void
    {
        $this->simple[$root] = [];
        $entries = $model::query()->orderBy('name')->get(['id', 'main_category_id', 'name'])->keyBy('id');
        foreach ($entries as $entry) {
            $label = $entry->name . ' [#' . $entry->id . ']';
            if (!$entry->main_category_id) {
                $this->simple[$root][$entry->id] = $label;
                continue;
            }
            $parent = $entries[$entry->main_category_id] ?? null;
            if (!$parent) {
                continue;
            }
            if (!$parent->main_category_id) {
                $this->dependent[$sub][$parent->id][$entry->id] = $label;
            } elseif (isset($entries[$parent->main_category_id]) && !$entries[$parent->main_category_id]->main_category_id) {
                $this->dependent[$child][$parent->id][$entry->id] = $label;
                $this->categoryParent[$parent->id][$sub] = (string) $parent->main_category_id;
            }
        }
    }

    private function names(array $values): array
    {
        $counts = array_count_values($values);

        foreach ($values as $key => $name) {
            if ($counts[$name] > 1) {
                $values[$key] = $name . ' [#' . $key . ']';
            }
        }

        return $values;
    }

    private function addList(string $name, array $options): string
    {
        $column = $this->listColumn++;
        $letter = Coordinate::stringFromColumnIndex($column);
        $this->lookupColumns[$column] = $options;
        $this->lookupNames[$name] = sprintf('$%s$1:$%s$%d', $letter, $letter, max(1, count($options)));

        return $name;
    }
}
