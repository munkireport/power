<?php
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Capsule\Manager as Capsule;
use Symfony\Component\Yaml\Yaml;

/**
 * Add required_wattage / underpowered columns, resolve required wattage from
 * adapter_requirements.yml, and grade adapter adequacy (0 sufficient, 1
 * underpowered, 2 reduced). Matches Power_model::adapter_adequacy().
 */
class PowerAdapterAdequacy extends Migration
{
    private $tableName = 'power';

    public function up()
    {
        $capsule = new Capsule();

        if (! $capsule::schema()->hasColumn($this->tableName, 'required_wattage')) {
            $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                $table->integer('required_wattage')->nullable()->after('wattage');
            });
        }

        if (! $capsule::schema()->hasColumn($this->tableName, 'underpowered')) {
            $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                // 0 sufficient, 1 underpowered, 2 reduced
                $table->boolean('underpowered')->default(false)->after('required_wattage');
            });
        }

        $mapping_file = dirname(__DIR__) . '/adapter_requirements.yml';
        if (! is_readable($mapping_file)) {
            return;
        }

        $data = Yaml::parseFile($mapping_file);
        if (! is_array($data)) {
            return;
        }

        $rows = Capsule::table('power as p')
            ->leftJoin('machine as m', 'p.serial_number', '=', 'm.serial_number')
            ->select(
                'p.serial_number',
                'p.wattage',
                'm.machine_desc',
                'm.machine_model',
                'm.cpu',
                'm.number_processors'
            )
            ->get();

        foreach ($rows as $row) {
            $required = $this->lookup_required_wattage(
                $data,
                $row->machine_desc ?? null,
                $row->machine_model ?? null,
                $row->cpu ?? null,
                $row->number_processors ?? null
            );

            $actual = isset($row->wattage) ? (int) $row->wattage : 0;
            $underpowered = 0;
            if ($required && $actual > 0) {
                $underpowered = $this->adapter_adequacy($actual, $required);
            }

            Capsule::table('power')
                ->where('serial_number', $row->serial_number)
                ->update([
                    'required_wattage' => $required,
                    'underpowered' => $underpowered,
                ]);
        }
    }

    public function down()
    {
        $capsule = new Capsule();
        if ($capsule::schema()->hasColumn($this->tableName, 'underpowered')) {
            $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                $table->dropColumn('underpowered');
            });
        }
        if ($capsule::schema()->hasColumn($this->tableName, 'required_wattage')) {
            $capsule::schema()->table($this->tableName, function (Blueprint $table) {
                $table->dropColumn('required_wattage');
            });
        }
    }

    private function lookup_required_wattage($data, $machine_desc, $machine_model, $cpu, $cores)
    {
        if (! $machine_desc && ! $machine_model && ! $cpu) {
            return null;
        }

        $cores = is_numeric($cores) ? (int) $cores : null;

        if ($machine_model) {
            foreach ($data as $value) {
                if (! $this->entry_has_model($value, $machine_model)) {
                    continue;
                }
                $wattage = $this->entry_wattage($value, $machine_model, $cpu, $cores);
                if ($wattage) {
                    return $wattage;
                }
                if (isset($value['variants']) && is_array($value['variants'])
                    && $this->variants_cover_model($value['variants'], $machine_model)) {
                    return null;
                }
            }
        }

        if ($machine_desc && isset($data[$machine_desc]) && is_array($data[$machine_desc])) {
            return $this->entry_wattage($data[$machine_desc], $machine_model, $cpu, $cores);
        }

        return null;
    }

    private function entry_wattage($value, $machine_model, $cpu, $cores)
    {
        if (! is_array($value)) {
            return null;
        }

        if (isset($value['variants']) && is_array($value['variants'])) {
            $from_variant = $this->variant_wattage($value['variants'], $machine_model, $cpu, $cores);
            if ($from_variant) {
                return $from_variant;
            }
            if ($this->variants_cover_model($value['variants'], $machine_model)) {
                return null;
            }
        }

        if (isset($value['required_wattage'])) {
            return (int) $value['required_wattage'];
        }

        return null;
    }

    private function variants_cover_model($variants, $machine_model)
    {
        if (! $machine_model) {
            return false;
        }
        foreach ($variants as $variant) {
            if (is_array($variant) && isset($variant['model']) && $variant['model'] === $machine_model) {
                return true;
            }
        }
        return false;
    }

    private function entry_has_model($value, $machine_model)
    {
        if (! is_array($value)) {
            return false;
        }
        if (isset($value['machine_models']) && is_array($value['machine_models'])) {
            return in_array($machine_model, $value['machine_models'], true);
        }
        return isset($value['machine_model']) && $value['machine_model'] === $machine_model;
    }

    private function chip_key($cpu)
    {
        if (! is_string($cpu) || $cpu === '') {
            return null;
        }
        $s = strtolower($cpu);
        foreach ([
            'm5 max', 'm5 pro', 'm4 max', 'm4 pro', 'm3 ultra', 'm3 max', 'm3 pro',
            'm2 ultra', 'm2 max', 'm2 pro', 'm1 ultra', 'm1 max', 'm1 pro', 'a18 pro',
            'm5', 'm4', 'm3', 'm2', 'm1',
        ] as $chip) {
            if (preg_match('/\b' . preg_quote($chip, '/') . '\b/', $s)) {
                return $chip;
            }
        }
        return null;
    }

    private function variant_wattage($variants, $machine_model, $cpu, $cores)
    {
        $cpu_key = $this->chip_key($cpu);
        $best = null;

        foreach ($variants as $variant) {
            if (! is_array($variant) || ! isset($variant['required_wattage'])) {
                continue;
            }
            if (isset($variant['model']) && $variant['model'] !== $machine_model) {
                continue;
            }

            $variant_cpu = isset($variant['cpu']) ? $this->chip_key($variant['cpu']) : null;
            if ($variant_cpu && $cpu_key && $variant_cpu !== $cpu_key) {
                continue;
            }
            if ((isset($variant['min_cores']) || isset($variant['max_cores'])) && $cores === null) {
                continue;
            }
            if (isset($variant['min_cores']) && $cores < (int) $variant['min_cores']) {
                continue;
            }
            if (isset($variant['max_cores']) && $cores > (int) $variant['max_cores']) {
                continue;
            }

            $score = 0;
            if (isset($variant['model']) && $machine_model && $variant['model'] === $machine_model) {
                $score += 4;
            }
            if ($variant_cpu && $cpu_key && $variant_cpu === $cpu_key) {
                $score += 2;
            }
            if (($cores !== null) && (isset($variant['min_cores']) || isset($variant['max_cores']))) {
                $score += 1;
            }

            if ($best === null || $score > $best['score']) {
                $best = ['score' => $score, 'wattage' => (int) $variant['required_wattage']];
            }
        }

        return $best ? $best['wattage'] : null;
    }

    private function adapter_adequacy($wattage, $required_wattage)
    {
        $actual = (int) $wattage;
        $required = (int) $required_wattage;
        if ($actual <= 0 || $required <= 0) {
            return 0;
        }

        $deficit = $required - $actual;
        $ratio = $actual / $required;
        if ($deficit <= 6 || $ratio >= 0.90) {
            return 0;
        }
        if (($actual + 10) / $required >= 0.65) {
            return 2;
        }

        return 1;
    }
}
