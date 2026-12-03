<h2 data-i18n="power.battery_tab"></h2>
<div id="battery-table"></div>

<div id="battery-msg" data-i18n="listing.loading" class="col-lg-12 text-center"></div>

<script>
$(document).on('appReady', function(){
    $.getJSON(appUrl + '/module/power/get_data/' + serialNumber, function(d){
        if( ! d || d.error ){
            // Change loading messages to no data
            $('#battery-msg').text(i18n.t('no_data'));
            $('#power-msg').text(i18n.t('no_data'));

            // Update the tab battery percent
            $('#battery-cnt').empty().hide()
                .removeClass('alert-success alert-warning alert-danger alert-info');

        } else {

            // Hide loading/no data message
            $('#battery-msg').text('');
            $('#power-msg').text('');

            var battery_rows = '';
            var adapter_rows = '';
            var ups_rows = '';
            var power_rows = '';
            var power_settings_rows = '';
            var thermal_load_rows = '';
            var assertions_rows = '';
            var battery_header_percent = '';
            var ups_header_percent = '';

            // 0 sufficient, 1 underpowered, 2 reduced; null = unplugged / unknown
            // (6W slack or >= 90%; reduced if current+10W >= 65%)
            var adapterAdequacy = function(actual, required){
                actual = parseInt(actual, 10) || 0;
                required = parseInt(required, 10) || 0;
                if (actual <= 0 || required <= 0) {
                    return null;
                }
                var deficit = required - actual;
                var ratio = actual / required;
                if (deficit <= 6 || ratio >= 0.90) {
                    return 0;
                }
                if ((actual + 10) / required >= 0.65) {
                    return 2;
                }
                return 1;
            }

            // Escape client-origin strings before HTML concatenation
            var esc = function(s){
                if (s === null || s === undefined) { return ''; }
                return $('<div>').text(String(s)).html();
            }
            // pmset -g sysload / IOSystemLoadAdvisory: Great | OK | Bad
            var sysLoadLabel = function(v){
                var raw = String(v == null ? '' : v).trim();
                if (!raw) { return ''; }
                var key = raw.toLowerCase();
                var cls = key === 'great' ? 'success'
                    : (key === 'ok' || key === 'good' ? 'info'
                    : (key === 'bad' || key === 'poor' ? 'danger' : 'default'));
                return '<span class="label label-' + cls + '">' + esc(raw) + '</span>';
            }
            var required_wattage_shown = false;

            // Process each key in the JSON array
            for (var prop in d){
                if (d[prop] !== 0 && d[prop] == '' && prop !== 'condition' || d[prop] == null){
                    // Do nothing for nulls to blank them
                    battery_rows = battery_rows

                } else if (prop == 'condition' && d[prop] != ""){

                    // Format battery condition (known values → i18n labels; unknown → escaped raw)
                    var rawCondition = String(d[prop]);
                    var conditionHtml = rawCondition == 'Good' ? '<span class="label label-success">'+i18n.t('power.widget.normal')+'</span>' :
                    rawCondition == 'Normal' ? '<span class="label label-success">'+i18n.t('power.widget.normal')+'</span>' :
                    rawCondition == 'Service Battery' ? '<span class="label label-warning">'+i18n.t('power.widget.service')+'</span>' :
                    rawCondition == 'ServiceBattery' ? '<span class="label label-warning">'+i18n.t('power.widget.service')+'</span>' :
                    rawCondition == 'Check Battery' ? '<span class="label label-warning">'+i18n.t('power.widget.check')+'</span>' :
                    rawCondition == 'CheckBattery' ? '<span class="label label-warning">'+i18n.t('power.widget.check')+'</span>' :
                    rawCondition == 'Replace Soon' ? '<span class="label label-warning">'+i18n.t('power.widget.soon')+'</span>' :
                    rawCondition == 'ReplaceSoon' ? '<span class="label label-warning">'+i18n.t('power.widget.soon')+'</span>' :
                    rawCondition == 'Fair' ? '<span class="label label-warning">'+i18n.t('power.widget.soon')+'</span>' :
                    rawCondition == 'Replace Now' ? '<span class="label label-danger">'+i18n.t('power.widget.now')+'</span>' :
                    rawCondition == 'ReplaceNow' ? '<span class="label label-danger">'+i18n.t('power.widget.now')+'</span>' :
                    rawCondition == 'Poor' ? '<span class="label label-danger">'+i18n.t('power.widget.now')+'</span>' :
                    rawCondition == 'No Battery' ? '<span class="label label-danger">'+i18n.t('power.widget.nobattery')+'</span>' :
                    '<span class="label label-default">'+esc(rawCondition)+'</span>';
                    $('#battery-condition').html(conditionHtml);

                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+conditionHtml+'</td></tr>';

                } else if (prop == 'condition' && d[prop] == ''){
                    // No battery — clear Show badge so reveal cannot resurrect it
                    $('#battery-cnt').empty().hide()
                        .removeClass('alert-success alert-warning alert-danger alert-info');

                // Permanent failure: Yes=danger, No=success
                } else if((prop == "permanentfailurestatus") && (d[prop] == 1 || d[prop] == "TRUE")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-danger">'+i18n.t('yes')+'</span></td></tr>';
                } else if((prop == "permanentfailurestatus") && (d[prop] == 0 || d[prop] == "FALSE")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-success">'+i18n.t('no')+'</span></td></tr>';

                // Format battery_rows yes/no (charging state — Yes=success, No=default)
                } else if((prop == "ischarging" || prop == "fullycharged" || prop == "externalconnected") && (d[prop] == 0 || d[prop] == "FALSE")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-default">'+i18n.t('no')+'</span></td></tr>';
                } else if((prop == "ischarging" || prop == "fullycharged" || prop == "externalconnected") && (d[prop] == 1 || d[prop] == "TRUE")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-success">'+i18n.t('yes')+'</span></td></tr>';

                // Format mAh
                } else if((prop == "packreserve" || prop == "design_capacity" || prop == "current_capacity" || prop == "max_capacity")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+' mAh</td></tr>';

                // Format cell voltage
                } else if((prop == "cellvoltage") && (d[prop] != ".")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';
                // Format voltage
                } else if(prop == "voltage" && d[prop] != "0.00" && d[prop] != "0"){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+" "+i18n.t('power.volts')+'</td></tr>';

                // Format lifetime current
                } else if(prop == "max_charge_current" || prop == "max_discharge_current"){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+((d[prop]/1000).toFixed(2))+' '+i18n.t('power.amps')+'</td></tr>';
                } else if(prop == "max_pack_voltage" || prop == "min_pack_voltage"){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+((d[prop]/1000).toFixed(2))+' '+i18n.t('power.volts')+'</td></tr>';

                // Format timeremaining, instanttimetoempty, avgtimetofull, avgtimetoempty
                } else if((prop == "timeremaining" || prop == "instanttimetoempty" || prop == "avgtimetofull" || prop == "avgtimetoempty") && d[prop] !== -1 && d[prop] !== '0' && d[prop] !== 0 && d[prop] !== '65535' && d[prop] !== 65535){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span title="'+esc(d[prop])+' '+i18n.t('power.minutes')+'">'+moment.duration(parseInt(d[prop]), "minutes").humanize()+'</span></td></tr>';

                // Format amperage and calculate charge/discharge watts
                } else if(prop == 'amperage' && d['voltage']){

                    var batt_watts = (d['amperage']*d['voltage']).toFixed(2);

                    if (d['amperage'] > 0){
                        battery_rows = battery_rows + '<tr><th>'+i18n.t('power.charging_watt')+'</th><td>'+batt_watts+" "+i18n.t('power.watts')+'</td></tr>';
                        battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+" "+i18n.t('power.amps')+'</td></tr>';

                    } else if (d['amperage'] < 0){
                        battery_rows = battery_rows + '<tr><th>'+i18n.t('power.discharging_watt')+'</th><td>'+batt_watts+" "+i18n.t('power.watts')+'</td></tr>';
                        battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+" "+i18n.t('power.amps')+'</td></tr>';
                    }

                // Format manufacture date
                } else if((prop == "manufacture_date") && (d[prop] === '1980-00-00' || d[prop] === '1980-01-01' || d[prop] == null || d[prop] == "Unknown")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td class="danger">'+i18n.t('power.widget.unknown')+'</td></tr>';

                } else if((prop == "manufacture_date")){

                    a = moment(d[prop])
                    b = a.diff(moment(), 'years', true)
                    if(a.diff(moment(), 'years', true) < -4){
                        battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td class="danger">'+esc(d[prop])+'</td></tr>';
                    } else {
                        battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';
                    }

                // Format max_percent
                } else if(prop == "max_percent"){
                    var cls = d[prop] > 89 ? 'success' : (d[prop] > 79 ? 'warning' : 'danger');
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%')+'</td></tr>';

                // Format current_percent (charge level: ≥50 ok, ≥20 warn, <20 danger)
                } else if(prop == "current_percent"){
                    cls = d[prop] >= 50 ? 'success' : (d[prop] >= 20 ? 'warning' : 'danger');
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%')+'</td></tr>';
                    battery_header_percent = progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%', 'width:190px;display:inline-flex;');

                    // Update the tab battery percent (match progress-bar severity)
                    var battBadgeClass = d[prop] >= 50 ? 'alert-success' : (d[prop] >= 20 ? 'alert-warning' : 'alert-danger');
                    $('#battery-cnt')
                        .removeClass('alert-success alert-warning alert-danger alert-info')
                        .addClass(battBadgeClass)
                        .text(d['current_percent']+"%")
                        .css('display', '');

                // Format temperature F/C
                } else if((prop == "temperature" || prop == "max_temperature" || prop == "min_temperature") && d[prop] >= 10 && d['temp_format'] >= "F"){
                    if (prop == "max_temperature" || prop == "min_temperature"){
                        // This vaule is stored differently
                        d[prop] = (d[prop]*100)
                    }
                    outtemp_c = (d[prop] / 100).toFixed(1)+"°C";
                    outtemp_f = (((d[prop] * 9/5 ) + 3200 ) / 100).toFixed(1)+"°F";           
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span title="'+outtemp_c+'">'+outtemp_f+'</span></td></tr>';
                } else if((prop == "temperature" || prop == "max_temperature" || prop == "min_temperature") && d[prop] >= 10){
                    if (prop == "max_temperature" || prop == "min_temperature"){
                        // This vaule is stored differently
                        d[prop] = (d[prop]*100)
                    }
                    outtemp_c = (d[prop] / 100).toFixed(1)+"°C";
                    outtemp_f = (((d[prop] * 9/5 ) + 3200 ) / 100).toFixed(1)+"°F";
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span title="'+outtemp_f+'">'+outtemp_c+'</span></td></tr>';

                // Add battery_rows strings
                } else if((prop == "batteryserialnumber" || prop == "manufacturer" || prop == "cycle_count" || prop == "designcyclecount")){
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';                    


                // Format adapter volts
                } else if(prop == "adapter_voltage"){
                    adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+" "+i18n.t('power.volts')+'</td></tr>';
                // Format adapter amperage
                } else if(prop == "adapter_current"){
                    adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+" "+i18n.t('power.amps')+'</td></tr>';
                // Format adapter watts and compare to required if available
                } else if(prop == "wattage"){
                    var watt_text = esc(d[prop]) + " " + i18n.t('power.watts');
                    adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.adapter_wattage')+'</th><td>'+watt_text+'</td></tr>';

                    // Required wattage when an adapter row exists (including 0W reports)
                    if (d['required_wattage']){
                        var required_text = esc(d['required_wattage']) + " " + i18n.t('power.watts');
                        var comparison = '';
                        var status = adapterAdequacy(d['wattage'], d['required_wattage']);
                        if (status === null && d['underpowered'] !== undefined && d['underpowered'] !== null) {
                            status = parseInt(d['underpowered'], 10);
                            if (isNaN(status)) { status = null; }
                        }
                        if (status === 1) {
                            comparison = ' <span class="label label-danger">' + i18n.t('power.underpowered') + '</span>';
                        } else if (status === 2) {
                            comparison = ' <span class="label label-warning">' + i18n.t('power.reduced') + '</span>';
                        } else if (status === 0) {
                            comparison = ' <span class="label label-success">' + i18n.t('power.sufficient') + '</span>';
                        }
                        adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.required_adapter_wattage')+'</th><td>'+required_text+comparison+'</td></tr>';
                        required_wattage_shown = true;
                    }

                } else if(prop == "required_wattage"){
                    // Shown with wattage above, or in the unplugged fallback after the loop

                // Format adapter description
                } else if(prop == "adapter_description" && d[prop] == "pd charger"){
                    adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.pd_charger')+'</td></tr>';
                } else if(prop == "adapter_description" && d[prop] !== "pd charger"){
                    adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';

                // Add adapter_rows strings
                } else if((prop == "adapter_id" || prop == "family_code" || prop == "adapter_serial_number" || prop == "adapter_name" || prop == "adapter_manufacturer")){
                    adapter_rows = adapter_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';

                // Format UPS time
                } else if((prop == "haltafter" || prop == "haltremain") && d[prop] >= 0){
                    ups_rows = ups_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span title="'+esc(d[prop])+' '+i18n.t('power.minutes')+'">'+moment.duration(parseInt(d[prop]), "minutes").humanize()+'</span></td></tr>';

                // Format ups charging status true/false
                } else if((prop == "ups_charging_status") && (d[prop] === "true " || d[prop] === "true")){
                    ups_rows = ups_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-success">'+i18n.t('power.charging')+'</span></td></tr>';
                } else if((prop == "ups_charging_status") && (d[prop] === "false " || d[prop] === "false")){
                    ups_rows = ups_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-default">'+i18n.t('power.no')+'</span></td></tr>';
                } else if(prop == "ups_charging_status"){
                    ups_rows = ups_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';

                // Format ups_percent (charge level: ≥50 ok, ≥20 warn, <20 danger)
                } else if(prop == "ups_percent"){

                    cls = d[prop] >= 50 ? 'success' : (d[prop] >= 20 ? 'warning' : 'danger');
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%')+'</td></tr>';
                    ups_header_percent = progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%', 'width:190px;display:inline-flex;');

                    // Update the tab battery percent (match progress-bar severity)
                    var upsBadgeClass = d[prop] >= 50 ? 'alert-success' : (d[prop] >= 20 ? 'alert-warning' : 'alert-danger');
                    $('#battery-cnt')
                        .removeClass('alert-success alert-warning alert-danger alert-info')
                        .addClass(upsBadgeClass)
                        .text(d["ups_percent"]+"%")
                        .css('display', '');

                // Format ups haltlevel
                } else if(prop == "haltlevel"){

                    cls = d[prop] > 89 ? 'success' : (d[prop] > 79 ? 'warning' : 'danger');
                    battery_rows = battery_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%')+'</td></tr>';
                    ups_header_percent = progressBarHtml(d[prop], 'progress-bar-'+cls, d[prop]+'%', 'width:190px;display:inline-flex;');

                // Add ups_rows strings
                } else if(prop == "ups_name"){
                    ups_rows = ups_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';


                // Format active_profile
                } else if((prop == "active_profile") && d[prop] == "AC Power"){
                    power_rows = power_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.ac_power')+'</td></tr>';
                } else if((prop == "active_profile") && d[prop] == 1 || d[prop] == "Battery Power"){
                    power_rows = power_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.battery_power')+'</td></tr>';
                } else if (prop == "active_profile"){
                    power_rows = power_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';

                // Add power_rows strings
                } else if(prop == "schedule"){
                    power_rows = power_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+String(d[prop]).split(/\r?\n/).map(esc).join('<br>')+'</td></tr>';
                // Add power_rows strings
                } else if(prop == "user_wake_count" || prop == "dark_wake_count" || prop == "sleep_count"){
                    power_rows = power_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';


                // Format hibernatemode
                } else if((prop == "hibernatemode") && (d[prop] == "1" || d[prop] == "25")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.hibernate')+' ('+esc(d[prop])+')</td></tr>';
                } else if((prop == "hibernatemode") && (d[prop] == "3")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.safe_sleep')+' ('+esc(d[prop])+')</td></tr>';
                } else if((prop == "hibernatemode") && (d[prop] == "0")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.sleep')+' ('+esc(d[prop])+')</td></tr>';
                } else if((prop == "hibernatemode") && (d[prop] !== null)){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';

                // Format standbydelay
                } else if((prop == "standbydelay") && d[prop] > 0){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span title="'+esc(d[prop])+' '+i18n.t('power.seconds')+'">'+moment.duration(parseInt(d[prop]), "seconds").humanize()+'</span></td></tr>';
                // Format displaysleep
                } else if((prop == "displaysleep" || prop == "disksleep" || prop == "autopoweroffdelay" || prop == "sleep") && d[prop] > 0){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span title="'+esc(d[prop])+' '+i18n.t('power.minutes')+'">'+moment.duration(parseInt(d[prop]), "minutes").humanize()+'</span></td></tr>';
                // Sleep Never = warning (machine never sleeps)
                } else if(prop == "sleep" && d[prop] == 0){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-warning">'+i18n.t('power.never')+'</span></td></tr>';
                // Format never (other timers)
                } else if((prop == "standbydelay" || prop == "displaysleep" || prop == "disksleep" || prop == "autopoweroffdelay") && d[prop] == 0){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.never')+'</td></tr>';

                // Format gpuswitch
                } else if((prop == "gpuswitch") && (d[prop] == "2")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.auto_gpu')+' ('+esc(d[prop])+')</td></tr>';
                } else if((prop == "gpuswitch") && (d[prop] == "1")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.widget.discreet')+' ('+esc(d[prop])+')</td></tr>';
                } else if((prop == "gpuswitch") && (d[prop] == "0")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+i18n.t('power.integrated')+' ('+esc(d[prop])+')</td></tr>';

                // Destroy FileVault keys on standby: Yes=hardening (success), No=keys kept in RAM (warning)
                } else if(prop == "destroyfvkeyonstandby" && (d[prop] == 1 || d[prop] == "TRUE")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-success">'+i18n.t('yes')+'</span></td></tr>';
                } else if(prop == "destroyfvkeyonstandby" && (d[prop] == 0 || d[prop] == "FALSE")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-warning">'+i18n.t('no')+'</span></td></tr>';

                // Format power_settings_rows yes/no
                } else if((prop == "standby" || prop == "halfdim" || prop == "sms" || prop == "networkoversleep" || prop == "autopoweroff" || prop == "ttyskeepawake" || prop == "acwake" || prop == "lidwake" || prop == "sleep_on_power_button" || prop == "autorestart" || prop == "powernap") && (d[prop] == 0 || d[prop] == "FALSE")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-default">'+i18n.t('no')+'</span></td></tr>';
                } else if((prop == "standby" || prop == "halfdim" || prop == "sms" || prop == "networkoversleep" || prop == "autopoweroff" || prop == "ttyskeepawake" || prop == "acwake" || prop == "lidwake" || prop == "sleep_on_power_button" || prop == "autorestart" || prop == "powernap") && (d[prop] == 1 || d[prop] == "TRUE")){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-info">'+i18n.t('yes')+'</span></td></tr>';
                    
                // Add power_settings_rows strings
                } else if(prop == "hibernatefile"){
                    power_settings_rows = power_settings_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';


                // Format cpu_scheduler_limit, cpu_speed_limit
                } else if(prop == "cpu_scheduler_limit" || prop == "cpu_speed_limit"){
                    thermal_load_rows = thermal_load_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'%</td></tr>';
                // System load advisory levels (Great / OK / Bad)
                } else if(prop == "combined_sys_load" || prop == "user_sys_load" || prop == "thermal_level" || prop == "battery_level"){
                    thermal_load_rows = thermal_load_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+sysLoadLabel(d[prop])+'</td></tr>';
                } else if(prop == "cpu_available_cpus"){
                    thermal_load_rows = thermal_load_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';


                // Assertions: Yes=warning (keeps awake), No=success
                } else if((prop == "externalmedia" || prop == "preventuseridlesystemsleep" || prop == "networkclientactive" || prop == "womp" || prop == "backgroundtask" || prop == "applepushservicetask" || prop == "preventuseridledisplaysleep" || prop == "preventsystemsleep" || prop == "userisactive") && (d[prop] == 0 || d[prop] == "FALSE")){
                    assertions_rows = assertions_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-success">'+i18n.t('power.no')+'</span></td></tr>';

                } else if((prop == "externalmedia" || prop == "preventuseridlesystemsleep" || prop == "networkclientactive" || prop == "womp" || prop == "backgroundtask" || prop == "applepushservicetask" || prop == "preventuseridledisplaysleep" || prop == "preventsystemsleep" || prop == "userisactive") && (d[prop] == 1 || d[prop] == "TRUE")){
                    assertions_rows = assertions_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td><span class="label label-warning">'+i18n.t('power.yes')+'</span></td></tr>';

                // Add assertions_rows strings
                } else if(prop == "sleep_prevented_by"){
                    assertions_rows = assertions_rows + '<tr><th>'+i18n.t('power.'+prop)+'</th><td>'+esc(d[prop])+'</td></tr>';
                }
            }

            // Finalize Show badge after loop: no battery must stay hidden even if
            // current_percent ran after the condition hide (for-in order varies).
            var noBattery = (d.condition === '' || d.condition === 'No Battery'
                || parseInt(d.design_capacity, 10) === 0);
            var hasUps = (d.ups_percent !== undefined && d.ups_percent !== null && d.ups_percent !== '');
            if (noBattery && !hasUps) {
                $('#battery-cnt').empty().hide()
                    .removeClass('alert-success alert-warning alert-danger alert-info');
            }

            // Modify the battery table rendering to use a row with columns
            if (battery_rows !== "" && d.condition != "" && d.current_percent >= 90){
                $('#battery-table').append(
                    $('<div class="row">').append(
                        $('<div class="col-lg-6 col-md-12">').append(
                            $('<div class="battery-info">').append(
                                $('<h4>').append(
                                    $('<i>').addClass('fa fa-battery-4')
                                ).append(
                                    ' '+i18n.t('power.battery')+'&nbsp;&nbsp;'+battery_header_percent
                                )
                            ).append(
                                $('<div style="max-width:450px;">').append(
                                    $('<table>').addClass('table table-striped table-condensed').append(
                                        $('<tbody>').append(battery_rows)
                                    )
                                )
                            )
                        )
                    )
                );
            }
            // Only show and sort battery table if data exists
            else if (battery_rows !== "" && d.condition != "" && d.current_percent >= 70){
                $('#battery-table').append(
                    $('<div class="row">').append(
                        $('<div class="col-lg-6 col-md-12">').append(
                            $('<div class="battery-info">').append(
                                $('<h4>').append(
                                    $('<i>').addClass('fa fa-battery-3')
                                ).append(
                                    ' '+i18n.t('power.battery')+'&nbsp;&nbsp;'+battery_header_percent
                                )
                            ).append(
                                $('<div style="max-width:450px;">').append(
                                    $('<table>').addClass('table table-striped table-condensed').append(
                                        $('<tbody>').append(battery_rows)
                                    )
                                )
                            )
                        )
                    )
                );
            }
            // Only show and sort battery table if data exists
            else if (battery_rows !== "" && d.condition != "" && d.current_percent >= 50){
                $('#battery-table').append(
                    $('<div class="row">').append(
                        $('<div class="col-lg-6 col-md-12">').append(
                            $('<div class="battery-info">').append(
                                $('<h4>').append(
                                    $('<i>').addClass('fa fa-battery-2')
                                ).append(
                                    ' '+i18n.t('power.battery')+'&nbsp;&nbsp;'+battery_header_percent
                                )
                            ).append(
                                $('<div style="max-width:450px;">').append(
                                    $('<table>').addClass('table table-striped table-condensed').append(
                                        $('<tbody>').append(battery_rows)
                                    )
                                )
                            )
                        )
                    )
                );
            }
            // Only show and sort battery table if data exists
            else if (battery_rows !== "" && d.condition != "" && d.current_percent < 50){
                $('#battery-table').append(
                    $('<div class="row">').append(
                        $('<div class="col-lg-6 col-md-12">').append(
                            $('<div class="battery-info">').append(
                                $('<h4>').append(
                                    $('<i>').addClass('fa fa-battery-1')
                                ).append(
                                    ' '+i18n.t('power.battery')+'&nbsp;&nbsp;'+battery_header_percent
                                )
                            ).append(
                                $('<div style="max-width:450px;">').append(
                                    $('<table>').addClass('table table-striped table-condensed').append(
                                        $('<tbody>').append(battery_rows)
                                    )
                                )
                            )
                        )
                    )
                );
            }
            // Only show and sort battery table if data exists
            else if (battery_rows !== "" && d.condition != null && d.condition.includes("No Battery")){
                $('#battery-table').append(
                    $('<div class="row">').append(
                        $('<div class="col-lg-6 col-md-12">').append(
                            $('<div class="battery-info">').append(
                                $('<h4>').append(
                                    $('<i>').addClass('fa fa-battery-0')
                                ).append(
                                    ' '+i18n.t('power.battery')+'&nbsp;&nbsp;'+battery_header_percent
                                )
                            ).append(
                                $('<div style="max-width:450px;">').append(
                                    $('<table>').addClass('table table-striped table-condensed').append(
                                        $('<tbody>').append(battery_rows)
                                    )
                                )
                            )
                        )
                    )
                );
            }

            // Show adapter table if we have adapter data OR required wattage info
            if ( adapter_rows !== "" || (d.required_wattage && d.required_wattage !== "")){
                // Hide no data message on battery tab, for Apple Silicon iMacs
                $('#battery-msg').text('');

                var final_adapter_rows = adapter_rows;
                // Unplugged: show required wattage once if not already rendered with a wattage row
                if (d.required_wattage && d.required_wattage !== "" && !required_wattage_shown && !(parseInt(d.wattage, 10) > 0)){
                    var required_text = esc(d.required_wattage) + " " + i18n.t('power.watts');
                    final_adapter_rows = final_adapter_rows + '<tr><th>'+i18n.t('power.required_adapter_wattage')+'</th><td>'+required_text+'</td></tr>';
                    required_wattage_shown = true;
                }

                // Find the existing row and append adapter to it
                var $powerInfoRow = $('#battery-table .row');
                if ($powerInfoRow.length > 0) {
                    // Append adapter to the existing row
                    $powerInfoRow.append(
                        $('<div class="col-lg-6 col-md-12">').append(
                            $('<div class="adapter-info">').append(
                                $('<h4>').append(
                                    $('<i>').addClass('fa fa-plug')
                                ).append(
                                    ' '+i18n.t('power.adapter')
                                )
                            ).append(
                                $('<div style="max-width:370px;">').append(
                                    $('<table>').addClass('table table-striped table-condensed').append(
                                        $('<tbody>').append(final_adapter_rows)
                                    )
                                )
                            )
                        )
                    );
                } else {
                    // If no row exists, create a new one with both battery and adapter
                    $('#battery-table').append(
                        $('<div class="row">').append(
                            $('<div class="col-lg-6 col-md-12">').append(
                                $('<div class="adapter-info">').append(
                                    $('<h4>').append(
                                        $('<i>').addClass('fa fa-plug')
                                    ).append(
                                        ' '+i18n.t('power.adapter')
                                    )
                                ).append(
                                    $('<div style="max-width:370px;">').append(
                                        $('<table>').addClass('table table-striped table-condensed').append(
                                            $('<tbody>').append(final_adapter_rows)
                                        )
                                    )
                                )
                            )
                        )
                    );
                }
            }

            // Only show and sort UPS table if data exists
            if ( ups_rows !== "" && d.ups_percent){
                // Hide no data message on battery tab
                $('#battery-msg').text('');

                $('#battery-table')
                    .append($('<h4>')
                        .append($('<i>')
                            .addClass('fa fa-truck'))
                        .append(' '+i18n.t('power.ups_status')))
                    .append($('<div style="max-width:550px;">')
                        .append($('<table>')
                            .addClass('table table-striped table-condensed')
                            .append($('<tbody>')
                                .append(ups_rows))));
            }

            // Only show and sort power options table if data exists
            if ( power_rows !== ""){
                $('#power-tab')
                    .append($('<h4>')
                        .append($('<i>')
                            .addClass('fa fa-bolt'))
                        .append(' '+i18n.t('power.power_options')))
                    .append($('<div style="max-width:775px;">')
                        .append($('<table>')
                            .addClass('table table-striped table-condensed')
                            .append($('<tbody>')
                                .append(power_rows))));
            }
            


            // Only show and sort power settings table if data exists
            if ( power_settings_rows !== ""){
                $('#power-tab')
                    .append($('<h4>')
                        .append($('<i>')
                            .addClass('fa fa-lightbulb-o'))
                        .append(' '+i18n.t('power.power_settings')))
                    .append($('<div style="max-width:500px;">')
                        .append($('<table>')
                            .addClass('table table-striped table-condensed')
                            .append($('<tbody>')
                                .append(power_settings_rows))));
            }

            // Only show thermal load table if data exists
            if ( thermal_load_rows !== ""){
                $('#power-tab')
                    .append($('<h4>')
                        .append($('<i>')
                            .addClass('fa fa-thermometer-three-quarters'))
                        .append(' '+i18n.t('power.thermal_load')))
                    .append($('<div style="max-width:370px;">')
                        .append($('<table>')
                            .addClass('table table-striped table-condensed')
                            .append($('<tbody>')
                                .append(thermal_load_rows))))
            }

            // Only show assertions table if data exists
            if ( assertions_rows !== ""){
                $('#power-tab')
                    .append($('<h4>')
                        .append($('<i>')
                            .addClass('fa fa-hand-paper-o'))
                        .append(' '+i18n.t('power.assertions')))
                    .append($('<div style="max-width:550px;">')
                        .append($('<table>')
                            .addClass('table table-striped table-condensed')
                            .append($('<tbody>')
                                .append(assertions_rows))))
            }
        }
    }).fail(function(){
        $('#battery-msg').text(i18n.t('error.loading'));
        $('#power-msg').text(i18n.t('error.loading'));
        // Fail ≠ no battery: show ? so transient errors don't wipe a good prefetch.
        $('#battery-cnt')
            .text('?')
            .removeClass('alert-success alert-warning alert-danger alert-info')
            .addClass('alert-warning')
            
            .css('display', '');
    });
});
</script>
