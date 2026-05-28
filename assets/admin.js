jQuery(function($){

    function log(msg){
        $('#log').append(msg + "\n");
    }
	function worker_log(msg){
        $('#worker-log').append(msg + "\n");
    }

    function runIndexer(){
        log('Running index sync...');
        $.post(ajaxurl, { action: 'cx_promi_index' }, function(){
            log('Index sync completed.');
        });
    }
	
	function recheckQueue(){
        log('Rechecking queue...');
        $.post(ajaxurl, { action: 'cx_promi_recheck_queue' }, function(){
            log('Rechecking completed.');
        });
    }

    function runWorker(){
        $.post(ajaxurl, { action: 'cx_promi_run_worker' }, function(res){
			worker_log('Worker progress: [' + res.data.curr_skus + '] ');
        });
    }
	
	function resumeCron(){
        $.post(ajaxurl, { action: 'cx_promi_resume_cron' }, function(){
            log('Cron started.');
        });
    }
	
	function pauseCron(){
        $.post(ajaxurl, { action: 'cx_promi_pause_cron' }, function(){
            log('Cron paused.');
        });
    }
	
	function progress(){
		$.post(ajaxurl, { action: 'cx_promi_fetch_queue' }, function(res){
			$("#cx-progress-running").text(res.data.running ?? 0);
			$("#cx-progress-pending").text(res.data.pending ?? 0);
			$("#cx-progress-done").text(res.data.done ?? 0);
			$("#cx-progress-total").text(res.data.total ?? 0);
        });
	}
	
	function run_sku(button){
		var sku = button.data('sku');
		
		button.prop('disabled', true).text('Processing...');
		
		$.post(ajaxurl, { action: 'cx_promi_process_sku', sku: sku })
			.done(function(response){
				if(response.success){
					button.text('Done');
				} else {
					button.text('Failed');
					console.error(response.data);
				}
			})
				.fail(function(){
				button.text('Error');
			})
				.always(function(){
				/*setTimeout(function(){
					button.prop('disabled', false).text('Run Now');
				}, 2000);*/
			});
	}
	
	function saveConfig(config){
        log('Saving...');
        $.post(ajaxurl, { config: config, action: 'cx_promi_config' }, function(){
            log('Config saved.');
        });
    }
	
	$('#run-worker').on('click', function(e){
		e.preventDefault();
		worker_log('Starting on-page worker...');

		let interval = parseInt($("#worker-interval").val(), 10);
		if (isNaN(interval) || interval <= 0) interval = 5000;

		setInterval(runWorker, interval);
	});

    $('#run-index').on('click', function(e){
        e.preventDefault();
        runIndexer();
    });
	
	$('#recheck-queue').on('click', function(e){
        e.preventDefault();
        recheckQueue();
    });

    $('#resume-cron').on('click', function(e){
        e.preventDefault();
        resumeCron();
		$(this).prop("disabled", true).text("Running...");
		$("#pause-cron").prop("disabled", false).text("Pause Cron.");
    });
	
	$('#pause-cron').on('click', function(e){
        e.preventDefault();
        pauseCron();
		$(this).prop("disabled", true).text("Paused.");
		$("#resume-cron").prop("disabled", false).text("Resume Cron.");
    });
	
	$('#save-config').on('click', function(e){
        e.preventDefault();
        saveConfig({
			'feed': $("#feed").val(),
			'batch': $("#batch").val()
		});
    });
	
	
	$('.cx-run-sku').on('click', function(e){
		e.preventDefault();
		var button = jQuery(this);
		run_sku(button);
    });
	
	
	$('#cx-add-ignore-rule').on('click', function(e){
        e.preventDefault();

        var data = {
            action: 'cx_promi_add_ignore_rule',
            sku: $('#cx_ignore_sku').val(),
            type: $('#cx_ignore_type').val(),
            field_key: $('#cx_ignore_key').val()
        };

        $('#cx-ignore-message').text('Saving...');

        $.post(ajaxurl, data, function(res){
            if(res.success){
                $('#cx-ignore-message').html('<span style="color:green;">Saved</span>');
                $('#cx_ignore_key').val('');
				setTimeout(function(){
					window.location.reload();
				}, 1000);
            } else {
                $('#cx-ignore-message').html('<span style="color:red;">Error: '+res.data+'</span>');
            }
        });
    });

    // 🔹 Add full SKU ignore
    $('#cx-add-ignore-sku').on('click', function(e){
        e.preventDefault();

        var data = {
            action: 'cx_promi_add_ignore_sku',
            sku: $('#cx_ignore_sku_full').val(),
            reason: $('#cx_ignore_reason').val()
        };

        $('#cx-ignore-sku-message').text('Saving...');

        $.post(ajaxurl, data, function(res){
            if(res.success){
                $('#cx-ignore-sku-message').html('<span style="color:green;">Saved</span>');
                $('#cx_ignore_sku_full').val('');
                $('#cx_ignore_reason').val('');
				setTimeout(function(){
					window.location.reload();
				}, 1000);
            } else {
                $('#cx-ignore-sku-message').html('<span style="color:red;">Error: '+res.data+'</span>');
            }
        });
    });
	    
	
	setInterval(progress, 5000);
	progress();
	
	
	
	
	let deleting = false;
	let step = 'products';
	$('#cx-delete-products').on('click', function(){

		let entered = $('#cx-delete-confirm-input').val();
		let actual  = $('#cx-delete-code-hidden').val();

		if(entered !== actual){
			alert('Confirmation code does not match.');
			return;
		}

		if(!confirm('FINAL WARNING: This will delete EVERYTHING (products + images). Continue?')){
			return;
		}

		deleting = true;
		step = 'products';

		$('#delete-log').text('Starting deletion...\n');

		runBatch();

		function runBatch(){

			if(!deleting) return;

			$.post(ajaxurl, {
				action: 'cx_promi_delete_all_products',
				code: entered,
				step: step
			}, function(res){

				if(!res.success){
					$('#delete-log').append('\nError: ' + (res.data || 'Unknown'));
					deleting = false;
					return;
				}

				// FINAL DONE
				if(res.data.done){
					$('#delete-log').append('\n✅ ' + res.data.message);
					deleting = false;
					return;
				}

				// SWITCH PHASE
				if(res.data.next === 'images' && step === 'products'){
					step = 'images';
					$('#delete-log').append('\n📦 Products done. Now deleting images...\n');
				}

				// PROGRESS OUTPUT
				if(step === 'products'){
					$('#delete-log').append(
						`\n🗑 Products deleted: ${res.data.deleted} | Remaining: ${res.data.remaining}`
					);
				}

				if(step === 'images'){
					$('#delete-log').append(
						`\n🖼 Images deleted: ${res.data.deleted} | Remaining: ${res.data.remaining}`
					);
				}

				setTimeout(runBatch, 300);
			});
		}
	});
	
});