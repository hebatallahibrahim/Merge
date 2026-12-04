<?php

namespace App\Crs\Imports;

use App\Crs\Helpers\CountryHelper;
use App\Crs\Models\NationalityProject;
use App\Crs\Models\Project;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProgramWorkbookImpact
{
    public const FIELDS = [
        'families_households' => 'Families / Households', 'individuals' => 'Individuals',
        'total_beneficiaries' => 'Total Beneficiaries', 'boys' => 'Boys', 'girls' => 'Girls',
        'total_children' => 'Total Children', 'adult_male' => 'Adult Male', 'adult_female' => 'Adult Female',
        'total_adults' => 'Total Adults', 'elderly_male' => 'Elderly Male', 'elderly_female' => 'Elderly Female',
        'total_elderly' => 'Total Elderly', 'disabled_male' => 'PWSN Male', 'disabled_female' => 'PWSN Female',
        'total_disabled' => 'Total PWSN', 'meat_protein' => 'Meat Protein', 'food_parcel' => 'Food Parcel',
        'calories' => 'Calories', 'meals' => 'Meals', 'wells' => 'Wells', 'water_truck' => 'Water Truck',
        'water_bottles' => 'Water Bottles', 'liters' => 'Liters', 'consultations' => 'Consultations',
        'surgeries' => 'Surgeries', 'trainees' => 'Trainees', 'shelter' => 'Shelter',
        'mothers_and_newborns' => 'Mothers And Newborns', 'shelter_displaced' => 'IDPs & Refugees',
        'orphans' => 'Orphans', 'animals' => 'Life Stock', 'masjid' => 'Mosque',
    ];

    private const TOTALS = [
        'total_children' => ['boys', 'girls'],
        'total_adults' => ['adult_male', 'adult_female'],
        'total_elderly' => ['elderly_male', 'elderly_female'],
        'total_disabled' => ['disabled_male', 'disabled_female'],
    ];
    private const DECIMALS = ['meat_protein', 'calories', 'meals', 'wells', 'liters', 'shelter', 'orphans', 'masjid'];

    public static function rowFields(): array
    {
        return array_diff_key(self::FIELDS, ['total_beneficiaries' => true]);
    }

    public function snapshots(Project $project): array
    {
        $rows = [];
        foreach ($project->nationalityImpactRows as $row) {
            foreach (self::rowFields() as $field => $label) {
                $rows[$row->getKey()][$field] = $this->numberOrNull($field, $row->{$field});
            }
        }

        return $rows;
    }

    public function values(Project $project, ?array $rows = null): array
    {
        $rows ??= $this->snapshots($project);
        $values = [];
        foreach (self::FIELDS as $field => $label) {
            $source = $field === 'total_beneficiaries' ? 'individuals' : $field;
            if (!$rows) {
                $attribute = $source === 'shelter_displaced' ? 'shelter_disabled' : $field;
                $values[$field] = $this->numberOrNull($field, $project->{$attribute} ?? $project->{$source});
                continue;
            }
            $numbers = [];
            foreach ($rows as $row) {
                $value = $row[$source];
                if (isset(self::TOTALS[$source])) {
                    [$a, $b] = self::TOTALS[$source];
                    $value = ($row[$a] ?? 0) + ($row[$b] ?? 0) ?: $value;
                }
                if ($value !== null) {
                    $numbers[] = $value;
                }
            }
            $values[$field] = $numbers ? array_sum($numbers) : null;
        }

        return $values;
    }

    public function number(string $field, mixed $value): int|float
    {
        $decimal = in_array($field, self::DECIMALS, true);
        $limit = isset(self::TOTALS[$field]) ? 2147483647 : 4294967295;
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0
            || (!$decimal && ((float) $value > $limit || floor((float) $value) !== (float) $value))
            || ($decimal && (float) $value >= 1e13)) {
            throw new RuntimeException(self::FIELDS[$field] . ($decimal
                ? ' must be a non-negative number below 10 trillion.'
                : ' must be a non-negative whole number no greater than ' . number_format($limit) . '.'));
        }

        return $decimal ? (float) $value : (int) $value;
    }

    public function plan(Project $project, array $main, array $sheet, array $exported, ?string $country): array
    {
        $current = $this->snapshots($project);
        $rows = [];
        foreach ($sheet as $id => $cells) {
            if (!isset($exported[$id], $current[$id])) {
                throw new RuntimeException('Use the exported impact rows on the Nationalities sheet.');
            }
            $changes = [];
            foreach ($cells as $field => $input) {
                $value = $this->number($field, $input);
                if ($value === $exported[$id][$field]) {
                    continue;
                }
                if ($value !== $current[$id][$field] && $current[$id][$field] !== $exported[$id][$field]) {
                    throw new RuntimeException(self::FIELDS[$field] . ' on the Nationalities sheet changed after export.');
                }
                $changes[$field] = $value;
            }
            if ($changes) {
                $rows[$id] = $this->validateTotals($current[$id], $changes);
            }
        }

        if ($main) {
            if ($rows || count($current) > 1) {
                throw new RuntimeException('Edit impact figures by nationality on the Nationalities sheet when a project has multiple impact rows, or when editing those rows directly.');
            }
            $beneficiaries = $main['total_beneficiaries'] ?? null;
            unset($main['total_beneficiaries']);
            if ($beneficiaries !== null) {
                if (isset($main['individuals']) && $main['individuals'] !== $beneficiaries) {
                    throw new RuntimeException('Individuals and Total Beneficiaries must match.');
                }
                $main['individuals'] = $beneficiaries;
            }
            $id = array_key_first($current);
            $base = $id === null ? array_intersect_key($this->values($project), self::rowFields()) : $current[$id];
            $rows[$id ?? 'new'] = $this->validateTotals($base, $main) + ($id === null ? array_filter($base, fn ($value) => $value !== null) : []);
        }

        if (!$rows) {
            return [];
        }

        $nationality = $country !== null && isset(CountryHelper::nationalities()[$country]) ? $country : 'GL';

        return ['before' => $current, 'rows' => $rows, 'nationality' => $nationality,
            'nationalities' => $project->nationalityImpactRows->pluck('nationality_code', 'id')->all()];
    }

    public function apply(Project $project, array $plan): void
    {
        if (!$plan) {
            return;
        }
        $project->setRelation('nationalityImpactRows', $project->nationalityImpactRows()->lockForUpdate()->get());
        if ($this->snapshots($project) !== $plan['before']) {
            throw new RuntimeException("Project {$project->serial_no} impact figures changed after preview.");
        }
        foreach ($plan['rows'] as $id => $values) {
            $query = DB::table('nationality_project')->where('project_id', $project->getKey());
            if ($id === 'new' || str_starts_with((string) $id, 'new:')) {
                $nationality = $id === 'new' ? $plan['nationality'] : substr($id, 4);
                $query->insert($values + ['project_id' => $project->getKey(), 'nationality_code' => $nationality,
                    'created_at' => now(), 'updated_at' => now()]);
            } else {
                $query->where('id', $id)->update($values + ['updated_at' => now()]);
            }
        }
        $project->shelter_disabled = DB::table('nationality_project')->where('project_id', $project->getKey())->sum('shelter_displaced');
        $project->syncImpactTotalsFromNationalities();
    }

    public function planCreation(Project $project, array $main, array $nationalities, ProgramWorkbookChoices $choices, string $country): array
    {
        if (!$nationalities) {
            return $this->plan($project, $main, [], [], $country);
        }
        if ($main) {
            throw new RuntimeException('Enter new impact figures on either Projects or Nationalities.');
        }
        $rows = [];
        $labels = [];
        foreach ($nationalities as $row) {
            $code = $choices->parse('nationality_code', $row['nationality']);
            $key = 'new:' . $code;
            if (isset($rows[$key])) {
                throw new RuntimeException('Each nationality can appear only once per new project.');
            }
            $values = [];
            foreach ($row['figures'] as $field => $value) {
                $values[$field] = $this->number($field, $value);
            }
            $rows[$key] = $this->validateTotals(array_fill_keys(array_keys(self::rowFields()), null), $values);
            $labels[$key] = $code;
        }

        return ['before' => [], 'rows' => $rows, 'nationalities' => $labels];
    }

    private function validateTotals(array $before, array $changes): array
    {
        $after = array_replace($before, $changes);
        if (array_key_exists('calories', $changes) || array_key_exists('meals', $changes)) {
            $meals = NationalityProject::mealsFromCalories((float) ($after['calories'] ?? 0));
            if ($meals > 0) {
                if (isset($changes['meals']) && (float) $changes['meals'] !== (float) $meals) {
                    throw new RuntimeException('Meals must match the count calculated from Calories.');
                }
                $changes['meals'] = $meals;
            }
        }
        foreach (self::TOTALS as $field => [$a, $b]) {
            if (!array_intersect_key($changes, array_flip([$field, $a, $b]))) {
                continue;
            }
            $sum = ($after[$a] ?? 0) + ($after[$b] ?? 0);
            if ($sum > 2147483647) {
                throw new RuntimeException(self::FIELDS[$field] . ' exceeds 2,147,483,647.');
            }
            if ($sum > 0 && isset($changes[$field]) && $changes[$field] !== $sum) {
                throw new RuntimeException(self::FIELDS[$field] . ' must match its breakdown when a breakdown is entered.');
            }
            if ($sum > 0 || (array_key_exists($a, $changes) || array_key_exists($b, $changes)) && !isset($changes[$field])) {
                $changes[$field] = $sum;
            }
        }

        return $changes;
    }

    private function numberOrNull(string $field, mixed $value): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return in_array($field, self::DECIMALS, true) ? (float) $value : (int) $value;
    }
}
