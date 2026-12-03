<?php $this->view('partials/head'); ?>

<div class="container">
    <div class="row">
        <div class="col-lg-12">
            <h3><span data-i18n="power.battery_report"></span> <span id="total-count" class='label label-primary'>…</span></h3>
            
            <table class="table table-striped table-condensed table-bordered">
                <thead>
                    <tr>
                        <th data-i18n="listing.computername" data-colname='machine.computer_name'></th>
                        <th data-i18n="serial" data-colname='reportdata.serial_number'></th>
                        <th data-i18n="username" data-colname='reportdata.long_username'></th>
                        <th data-i18n="power.listing.designed" data-colname='power.design_capacity'></th>
                        <th data-i18n="power.listing.capacity" data-colname='power.max_capacity'></th>
                        <th data-i18n="power.listing.cycles" data-colname='power.cycle_count'></th>
                        <th data-i18n="power.listing.health" data-colname='power.max_percent'></th>
                        <th data-i18n="power.listing.condition" data-colname='power.condition'></th>
                        <th data-i18n="power.listing.current" data-colname='power.current_capacity'></th>
                        <th data-i18n="power.listing.charged" data-colname='power.current_percent'></th>
                        <?php
                        $temperature_unit=conf('temperature_unit');
                        if ( $temperature_unit == "F" ) {
                            echo "<th data-colname='power.temperature'>Temp°F</th>";
                        } else {
                            echo "<th data-colname='power.temperature'>Temp°C</th>";
                        }
                        ?>
                        <th data-i18n="power.listing.manufactured" data-colname='power.manufacture_date'></th>
                        <th data-i18n="power.wattage" data-colname='power.wattage'></th>
                        <th data-i18n="power.required_adapter_wattage" data-colname='power.required_wattage' data-searchable="true" data-sortable="true"></th>
                        <th data-i18n="power.adapter_adequacy" data-colname='power.underpowered' data-searchable="true" data-sortable="true"></th>
                        <th data-i18n="model" data-colname='machine.machine_model'></th>
                        <th data-i18n="listing.checkin" data-sort="desc" data-colname='reportdata.timestamp'></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td data-i18n="listing.loading" colspan="17" class="dataTables_empty"></td>
                    </tr>
                </tbody>
            </table>
        </div> <!-- /span 13 -->
    </div> <!-- /row -->
</div>  <!-- /container -->

<script type="text/javascript">

    function tipProgressBarHtml(widthPercent, barClass, label) {
        return '<div class="progress">' + '<div class="progress-bar ' + barClass + '" role="progressbar" 'style="width: ' + widthPercent + '%;">' + label + '</div>' + '</div>';
    }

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

    // Filters for Power module
    var wattageFilter = function(colNumber, d){
        // Look for 'watts' or 'watt' keyword
        if(d.search.value.match(/(\d+)\s*watts?$/i))
        {
            // Extract the number from the search value (e.g., "45 watts" -> "45")
            var wattValue = d.search.value.replace(/(\d+)\s*watts?$/i, '$1');
            
            // Add column specific search for the wattage column
            d.columns[colNumber].search.value = '= ' + wattValue;
            
            // Clear global search
            d.search.value = '';
        }
        
        // Look for ranges like "40-60 watts"
        if(d.search.value.match(/(\d+)\s*-\s*(\d+)\s*watts?$/i))
        {
            // Extract the range values
            var matches = d.search.value.match(/(\d+)\s*-\s*(\d+)\s*watts?$/i);
            var minWatt = matches[1];
            var maxWatt = matches[2];
            
            // Add column specific search for range
            d.columns[colNumber].search.value = ' BETWEEN ' + minWatt + ' AND ' + maxWatt;
            
            // Clear global search
            d.search.value = '';
        }
        
        // Look for comparison operators like "> 60 watts", "< 45 watts", etc.
        if(d.search.value.match(/([<>=])\s*(\d+)\s*watts?$/i))
        {
            // Extract the operator and value
            var matches = d.search.value.match(/([<>=])\s*(\d+)\s*watts?$/i);
            var operator = matches[1];
            var wattValue = matches[2];
            
            // Add column specific search with operator
            d.columns[colNumber].search.value = operator + ' ' + wattValue;
            
            // Clear global search
            d.search.value = '';
        }

        // Map widget hash tokens to a single column search (Tablequery ORs
        // separate column filters, so required_wattage must AND here).
        if(d.search.value.match(/^underpowered_reduced$/)){
            for (var i = 0; i < d.columns.length; i++){
                if (d.columns[i].name === 'power.underpowered'){
                    d.columns[i].search.value = '= 2 AND power.required_wattage > 0 AND power.wattage > 0';
                }
            }
            d.search.value = '';
        } else if(d.search.value.match(/^underpowered(_yes)?$/)){
            for (var i = 0; i < d.columns.length; i++){
                if (d.columns[i].name === 'power.underpowered'){
                    d.columns[i].search.value = '= 1 AND power.required_wattage > 0 AND power.wattage > 0';
                }
            }
            d.search.value = '';
        } else if(d.search.value.match(/^underpowered_no$/)){
            for (var i = 0; i < d.columns.length; i++){
                if (d.columns[i].name === 'power.underpowered'){
                    d.columns[i].search.value = '= 0 AND power.required_wattage > 0 AND power.wattage > 0';
                }
            }
            d.search.value = '';
        }
    }

    $(document).on('appUpdate', function(e){

        if ($.fn.dataTable.isDataTable('.table')) {
            $('.table').DataTable().ajax.reload();
        }
        return;

    });

    $(document).on('appReady', function(e, lang) {

        // Get modifiers from data attribute
        var mySort = [], // Initial sort
            hideThese = [], // Hidden columns
            col = 0, // Column counter
            runtypes = [], // Array for runtype column
            columnDefs = [{ visible: false, targets: hideThese }]; //Column Definitions

        $('.table th').map(function(){

            columnDefs.push({name: $(this).data('colname'), targets: col, render: $.fn.dataTable.render.text()});

            if($(this).data('sort')){
              mySort.push([col, $(this).data('sort')])
            }

            if($(this).data('hide')){
              hideThese.push(col);
            }

            col++
        });

        if ($.fn.dataTable.isDataTable('.table')) {
            return;
        }

        oTable = $('.table').dataTable( {
            ajax: {
                url: appUrl + '/datatables/data',
                type: "POST",
                data: function(d){
                    d.mrColNotEmptyBlank = "power.condition";

                    // Look for 'between' statement todo: make generic
                    if(d.search.value.match(/^\d+% max_percent \d+%$/))
                    {
                        // Add column specific search
                        d.columns[6].search.value = d.search.value.replace(/(\d+%) max_percent (\d+%)/, function(m, from, to){return ' BETWEEN ' + parseInt(from) + ' AND ' + parseInt(to)});
                        // Clear global search
                        d.search.value = '';
                    }

                    // Look for a bigger/smaller/equal statement
                    if(d.search.value.match(/^max_percent [<>=] \d+%$/))
                    {
                        // Add column specific search
                        d.columns[6].search.value = d.search.value.replace(/.*([<>=] )(\d+%)$/, function(m, o, content){return o + parseInt(content)});
                        // Clear global search
                        d.search.value = '';
                    }

                    // Apply the wattage filter (column 12) and map underpowered tokens
                    wattageFilter(12, d);
                }
            },
            dom: mr.dt.buttonDom,
            buttons: mr.dt.buttons,
            order: mySort,
            columnDefs: columnDefs,
            createdRow: function( nRow, aData, iDataIndex ) {
                // Update name in first column to link
                var name=$('td:eq(0)', nRow).text();
                if(name == ''){name = "No Name"};
                var sn=$('td:eq(1)', nRow).text();
                var link = mr.getClientDetailLink(name, sn, '#tab_battery-tab');
                $('td:eq(0)', nRow).html(link);

                // Format designed capacity
                var capacity=$('td:eq(3)', nRow).text();
                if (capacity != "" && (capacity)) {
                    $('td:eq(3)', nRow).text(capacity+' mAh').addClass('text-right');
                } else {
                    $('td:eq(3)', nRow).text('');
                }

                // Format maximum capacity
                var capacity=$('td:eq(4)', nRow).text();
                if (capacity != "" && (capacity)) {
                    $('td:eq(4)', nRow).text(capacity+' mAh').addClass('text-right');
                } else {
                    $('td:eq(4)', nRow).text('');
                }

                // Format cycles
                var cycles=$('td:eq(5)', nRow).text();
                if (cycles != "" && (cycles)) {
                    $('td:eq(5)', nRow).text(cycles+'').addClass('text-right');
                } else {
                    $('td:eq(5)', nRow).text('');
                }

                // Format battery health
                var max_percent=$('td:eq(6)', nRow).text();
                if (max_percent != "" && (max_percent)) {
                    var cls = max_percent > 89 ? 'success' : (max_percent > 79 ? 'warning' : 'danger');
                    $('td:eq(6)', nRow).html(tipProgressBarHtml(max_percent, 'progress-bar-'+cls, max_percent+'%'));
                } else {
                    $('td:eq(6)', nRow).text('');
                }

                // Format battery condition
                var status=$('td:eq(7)', nRow).text();
                status = status == 'Good' ? '<span class="label label-success">'+i18n.t('power.widget.normal')+'</span>' :
                status = status == 'Normal' ? '<span class="label label-success">'+i18n.t('power.widget.normal')+'</span>' :
                status = status == 'Service Battery' ? '<span class="label label-warning">'+i18n.t('power.widget.service')+'</span>' :
                status = status == 'ServiceBattery' ? '<span class="label label-warning">'+i18n.t('power.widget.service')+'</span>' :
                status = status == 'Check Battery' ? '<span class="label label-warning">'+i18n.t('power.widget.check')+'</span>' :
                status = status == 'CheckBattery' ? '<span class="label label-warning">'+i18n.t('power.widget.check')+'</span>' :
                status = status == 'Replace Soon' ? '<span class="label label-warning">'+i18n.t('power.widget.soon')+'</span>' :
                status = status == 'ReplaceSoon' ? '<span class="label label-warning">'+i18n.t('power.widget.soon')+'</span>' :
                status = status == 'Fair' ? '<span class="label label-warning">'+i18n.t('power.widget.soon')+'</span>' :
                status = status == 'Replace Now' ? '<span class="label label-danger">'+i18n.t('power.widget.now')+'</span>' :
                status = status == 'ReplaceNow' ? '<span class="label label-danger">'+i18n.t('power.widget.now')+'</span>' :
                status = status == 'Poor' ? '<span class="label label-danger">'+i18n.t('power.widget.now')+'</span>' :
                status = status == '' ? '<span class="label label-danger">'+i18n.t('power.widget.nobattery')+'</span>' :
                (status === 'No Battery' ? '<span class="label label-danger">'+i18n.t('power.widget.nobattery')+'</span>' : '')
                $('td:eq(7)', nRow).html(status)

                // Format current charge
                var charge=$('td:eq(8)', nRow).text();
                if (charge != "" && (charge)) {
                    $('td:eq(8)', nRow).text(charge+' mAh').addClass('text-right');
                } else {
                    $('td:eq(8)', nRow).text('');
                }

                // Format percentage (charge level: ≥50 ok, ≥20 warn, <20 danger)
                var charge=$('td:eq(9)', nRow).text();
                if (charge != "" && (charge)) {
                    var cls = charge >= 50 ? 'success' : (charge >= 20 ? 'warning' : 'danger');
                    $('td:eq(9)', nRow).html(tipProgressBarHtml(charge, 'progress-bar-'+cls, charge+'%'));
                } else {
                    $('td:eq(9)', nRow).text('');
                }

                // Format temperature
                // Check config for temperature_unit °C or °F
                // °C * 9/5 + 32 = °F
                var temperature=$('td:eq(10)', nRow).text();
                if (temperature != "" ){
                    var temperature_unit = "<?=conf('temperature_unit')?>";
                    if ( temperature_unit == "F" ){
                        // Fahrenheit
                        if ( temperature == 0 || temperature == "" ){
                            temperature_c = "";
                            temperature_f = "";
                        } else {
                            temperature_c = (temperature / 100).toFixed(1)+"°C";
                            temperature_f = (((temperature * 9/5 ) + 3200 ) / 100).toFixed(1)+"°F";
                        }
                        $('td:eq(10)', nRow).html('<span title="'+temperature_c+'">'+temperature_f+'</span>').addClass('text-right');
                    } else {
                        // Celsius
                        if ( temperature == 0 || temperature == "" ){
                            temperature_c = "";
                            temperature_f = "";
                        } else {
                            temperature_c = (temperature / 100).toFixed(1)+"°C";
                            temperature_f = (((temperature * 9/5 ) + 3200 ) / 100).toFixed(1)+"°F";
                        }
                        $('td:eq(10)', nRow).html('<span title="'+temperature_f+'">'+temperature_c+'</span>').addClass('text-right');
                    }
                } else {
                    $('td:eq(10)', nRow).text("");
                }

                // Format Manufacture date
                var date=$('td:eq(11)', nRow).text();
                if(date === '1980-00-00' || date === '1980-01-01' || date == null || date == "Unknown"){
                    $('td:eq(11)', nRow).addClass('text-right danger').text(i18n.t('power.widget.unknown'));
                } else {
                    if(date){
                        a = moment(date)
                        b = a.diff(moment(), 'years', true)
                        if(a.diff(moment(), 'years', true) < -4)
                        {
                            $('td:eq(11)', nRow).addClass('danger')
                        }
                        $('td:eq(11)', nRow).addClass('text-right').html('<span title="'+date+'">'+moment(date).fromNow()+'</span>');
                    }
                }

                // Format wattage
                var wattage=$('td:eq(12)', nRow).text();
                if (wattage != "" && (wattage)) {
                    $('td:eq(12)', nRow).html(wattage+" "+i18n.t('power.watts'));
                } else {
                    $('td:eq(12)', nRow).text('');
                }

                // Format required wattage (simple)
                var required_wattage=$('td:eq(13)', nRow).text();
                if (required_wattage != "" && (required_wattage)) {
                    var wattage_text = required_wattage+" "+i18n.t('power.watts');
                    $('td:eq(13)', nRow).html(wattage_text);
                } else {
                    $('td:eq(13)', nRow).text('');
                }

                // Adapter adequacy: 0 sufficient, 1 underpowered, 2 reduced; blank if unplugged
                var underpowered_val = $('td:eq(14)', nRow).text();
                var actualW = parseInt($('td:eq(12)', nRow).text()) || 0;
                var reqW = parseInt($('td:eq(13)', nRow).text()) || 0;
                var status = adapterAdequacy(actualW, reqW);
                if (status === null && underpowered_val !== '' && actualW > 0 && reqW > 0) {
                    status = parseInt(underpowered_val, 10);
                    if (isNaN(status)) { status = null; }
                }
                if (status === 0) {
                    $('td:eq(14)', nRow).html('<span class="label label-success">'+i18n.t('power.sufficient')+'</span>');
                } else if (status === 1) {
                    $('td:eq(14)', nRow).html('<span class="label label-danger">'+i18n.t('power.underpowered')+'</span>');
                } else if (status === 2) {
                    $('td:eq(14)', nRow).html('<span class="label label-warning">'+i18n.t('power.reduced')+'</span>');
                } else {
                    $('td:eq(14)', nRow).text('');
                }

                // Format machine model
                var model=$('td:eq(15)', nRow).text();
                if (model != "" && (model)) {
                    $('td:eq(15)', nRow).text(model);
                } else {
                    $('td:eq(15)', nRow).text('');
                }

                // Format Check-In timestamp
                var checkin = $('td:eq(16)', nRow).text();
                if (checkin != "" && (checkin)) {
                    // Try to parse as Unix timestamp first
                    var timestamp = parseInt(checkin);
                    if (!isNaN(timestamp) && timestamp > 1000000000) {
                        // Unix timestamp (seconds since epoch)
                        var date = new Date(timestamp * 1000);
                        $('td:eq(16)', nRow).html('<span title="'+moment(date).format('llll')+'">'+moment(date).fromNow()+'</span>');
                    } else {
                        // Try to parse as ISO date string
                        var date = moment(checkin);
                        if (date.isValid()) {
                            $('td:eq(16)', nRow).html('<span title="'+date.format('llll')+'">'+date.fromNow()+'</span>');
                        } else {
                            // Fallback to raw display
                            $('td:eq(16)', nRow).text(checkin);
                        }
                    }
                } else {
                    $('td:eq(16)', nRow).text('');
                }
            }
        });

        // Use hash as search query (widget search_component → wattageFilter)
        if(window.location.hash.substring(1))
        {
            oTable.fnFilter(decodeURIComponent(window.location.hash.substring(1)));
        }
        
    });
</script>

<?php $this->view('partials/foot')?>
