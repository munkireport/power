<?php
/**
 * power status module class
 *
 * @package munkireport
 * @author
 **/
class Power_controller extends Module_controller
{
    /*** Protect methods with auth! ****/
    public function __construct()
    {
        // Store module path
        $this->module_path = dirname(__FILE__);
    }

    /**
     * Get required adapter wattage for a given marketing model name.
     *
     * @param string $model_desc Marketing model name from machine.machine_desc
     * @param string $machine_model Optional specific machine model identifier
     * @return int|null
     */
    private function get_required_wattage_for_model($model_desc, $machine_model = null, $cpu = null, $cores = null)
    {
        $pm = new Power_model;
        return $pm->lookup_required_wattage($model_desc, $machine_model, $cpu, $cores);
    }

    /**
     * Default method
     *
     * @author AvB
     **/
    public function index()
    {
        echo "You've loaded the power module!";
    }

    /**
     * Get Power Statistics
     *
     *
     **/
    public function get_stats()
    {
        // Require authorization
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 401);
            return;
        }

        // Buckets: danger <80, warning 80–89, success ≥90 (matches widget search_component)
        $sql = "SELECT COUNT(CASE WHEN max_percent > 89 THEN 1 END) AS success,
                        COUNT(CASE WHEN max_percent BETWEEN 80 AND 89 THEN 1 END) AS warning,
                        COUNT(CASE WHEN max_percent BETWEEN 0 AND 79 THEN 1 END) AS danger
                        FROM power
                        LEFT JOIN reportdata USING(serial_number)
                        ".get_machine_group_filter();

        $pm = new Power_model;
        $row = current($pm->query($sql));
        $out = [];
        if ($row) {
            $out[] = ['label' => 'success', 'count' => (int) ($row->success ?? 0)];
            $out[] = ['label' => 'warning', 'count' => (int) ($row->warning ?? 0)];
            $out[] = ['label' => 'danger', 'count' => (int) ($row->danger ?? 0)];
        }
        jsonView($out);
    }

    /**
     * Get conditions
     *
     * @return void
     * @author AvB
     **/
    public function conditions()
    {
        // Require authorization
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 401);
            return;
        }

        $sql = "SELECT COUNT(CASE WHEN `condition` = 'Normal' OR `condition` = 'Good' THEN 1 END) AS good,
                        COUNT(CASE WHEN `condition` IN ('Service Battery','ServiceBattery','Service','Check Battery','CheckBattery') THEN 1 END) AS service,
                        COUNT(CASE WHEN `condition` = 'Replace Soon' OR `condition` = 'ReplaceSoon' OR `condition` = 'Fair' THEN 1 END) AS fair,
                        COUNT(CASE WHEN `condition` = 'Replace Now' OR `condition` = 'ReplaceNow' OR `condition` = 'Poor' THEN 1 END) AS poor,
                        COUNT(CASE WHEN `condition` = 'No Battery' OR `condition` = 'NoBattery' THEN 1 END) AS missing
                        FROM power
                        LEFT JOIN reportdata USING (serial_number)
                        ".get_machine_group_filter();

        $queryobj = new Power_model();
        $row = current($queryobj->query($sql));
        $out = [];
        if ($row) {
            $out[] = ['label' => 'poor', 'count' => (int) ($row->poor ?? 0)];
            $out[] = ['label' => 'service', 'count' => (int) ($row->service ?? 0)];
            $out[] = ['label' => 'fair', 'count' => (int) ($row->fair ?? 0)];
            $out[] = ['label' => 'good', 'count' => (int) ($row->good ?? 0)];
            $out[] = ['label' => 'missing', 'count' => (int) ($row->missing ?? 0)];
        }
        jsonView($out);
    }

    /**
     * Get data for wattage widget
     *
     * @return void
     * @author tuxudo
     **/
    public function get_wattage()
    {
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 401);
            return;
        }
        
        $sql = "SELECT COUNT(CASE WHEN wattage <> '' AND wattage IS NOT NULL THEN 1 END) AS count, wattage
                FROM power
                LEFT JOIN reportdata USING (serial_number)
                ".get_machine_group_filter()."
                AND wattage <> '' AND wattage IS NOT NULL
                GROUP BY wattage
                ORDER BY count DESC";

        $out = [];
        $queryobj = new Power_model();
        foreach($queryobj->query($sql) as $item){
                $out[] = ['count' => $item->count, 'wattage' => $item->wattage." Watts"];
        }
        jsonView($out);
    }

    /**
     * Retrieve data in json format
     *
     **/
    public function get_data($serial_number = '')
    {
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 401);
            return;
        }

        $serial_number = preg_replace("/[^A-Za-z0-9_-]+/", '', $serial_number);

        if (empty($serial_number)) {
            jsonView(['error' => 'Invalid serial number'], 400);
            return;
        }

        if (! authorized_for_serial($serial_number)) {
            jsonView(['error' => 'Unauthorized access to device data'], 403);
            return;
        }

        $sql = "SELECT `manufacture_date`, `design_capacity`, `max_capacity`, `max_percent`, `current_capacity`, `current_percent`, `cycle_count`, `designcyclecount`, `condition`, `temperature`, `externalconnected`, `ischarging`, `fullycharged`, `avgtimetofull`, `avgtimetoempty`, `timeremaining`, `instanttimetoempty`, `amperage`, `voltage`, `cellvoltage`, `permanentfailurestatus`, `manufacturer`, `batteryserialnumber`, `packreserve`, `max_charge_current`, `max_discharge_current`, `max_pack_voltage`, `min_pack_voltage`, `max_temperature`, `min_temperature`, `adapter_name`, `adapter_description`, `adapter_manufacturer`, `wattage`, `required_wattage`, `underpowered`, `adapter_current`, `adapter_voltage`, `adapter_id`, `family_code`, `adapter_serial_number`, `ups_name`, `ups_percent`, `ups_charging_status`, `haltlevel`, `haltafter`, `haltremain`, `active_profile`, `schedule`, `sleep_count`, `dark_wake_count`, `user_wake_count`, `standbydelay`, `standby`, `womp`, `halfdim`, `hibernatefile`, `gpuswitch`, `sms`, `networkoversleep`, `disksleep`, `sleep`, `autopoweroffdelay`, `hibernatemode`, `autopoweroff`, `ttyskeepawake`, `displaysleep`, `acwake`, `lidwake`, `sleep_on_power_button`, `powernap`, `autorestart`, `destroyfvkeyonstandby`, `cpu_scheduler_limit`, `cpu_available_cpus`, `cpu_speed_limit`, `combined_sys_load`, `user_sys_load`, `battery_level`, `thermal_level`, `backgroundtask`, `applepushservicetask`, `userisactive`, `preventuseridledisplaysleep`, `preventsystemsleep`, `externalmedia`, `preventuseridlesystemsleep`, `networkclientactive`, `sleep_prevented_by`
                        FROM power 
                        LEFT JOIN reportdata USING (serial_number)
                        ".get_machine_group_filter()."
                        AND serial_number = ?";

        $queryobj = new Power_model;
        $results = $queryobj->query($sql, [$serial_number]);

        if (empty($results)) {
            // Authorized serial with no power row yet — still resolve required wattage
            $power_data = new stdClass();
            $power_data->wattage = null;
        } else {
            $power_data = $results[0];
        }

        // Always re-resolve from YAML so core-split / ID fixes apply before re-report
        $machine = \Machine_model::select('machine_desc', 'machine_model', 'cpu', 'number_processors')
            ->where('serial_number', $serial_number)
            ->first();

        $required_wattage = $this->get_required_wattage_for_model(
            $machine ? $machine->machine_desc : null,
            $machine ? $machine->machine_model : null,
            $machine ? $machine->cpu : null,
            $machine ? $machine->number_processors : null
        );

        if ($required_wattage) {
            $power_data->required_wattage = $required_wattage;
            $actual = isset($power_data->wattage) ? intval($power_data->wattage) : 0;
            $power_data->underpowered = Power_model::adapter_adequacy($actual, $required_wattage);
        } else {
            $power_data->required_wattage = null;
            $power_data->underpowered = null;
        }

        $power_data->temp_format = conf('temperature_unit');
        jsonView($power_data);
    }

    /**
     * Get adapter adequacy statistics for widget
     *
     * @return void
     */
    public function get_underpowered_stats()
    {
        if (! $this->authorized()) {
            jsonView(['error' => 'Not authorized'], 401);
            return;
        }

        $sql = "SELECT
                    COUNT(CASE WHEN p.underpowered = 1 THEN 1 END) AS underpowered,
                    COUNT(CASE WHEN p.underpowered = 2 THEN 1 END) AS reduced,
                    COUNT(CASE WHEN p.underpowered = 0 THEN 1 END) AS sufficient
                FROM power p
                LEFT JOIN reportdata USING (serial_number)
                WHERE p.required_wattage IS NOT NULL
                AND p.required_wattage > 0
                AND p.wattage IS NOT NULL
                AND p.wattage > 0
                AND p.condition != ''
                ".get_machine_group_filter('AND');

        $pm = new Power_model;
        $row = current($pm->query($sql));
        if (! $row) {
            $row = (object) ['underpowered' => 0, 'reduced' => 0, 'sufficient' => 0];
        }

        jsonView([
            ['label' => 'underpowered', 'count' => (int) ($row->underpowered ?? 0)],
            ['label' => 'reduced', 'count' => (int) ($row->reduced ?? 0)],
            ['label' => 'sufficient', 'count' => (int) ($row->sufficient ?? 0)],
        ]);
    }
} // END class Power_controller
