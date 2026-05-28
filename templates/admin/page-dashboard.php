<?php
if ( ! defined( 'ABSPATH' ) ) exit;

?>
<div class="wrap">
	<h1>CX Promi Sync</h1>

	<div class="cx-box">
		<h3>
			Queue Stats:
		</h3>
		<strong>Running: </strong> <span id="cx-progress-running"></span><br/>
		<strong>Pending: </strong> <span id="cx-progress-pending"></span><br/>
		<strong>Done: </strong> <span id="cx-progress-done"></span><br/>
		<strong>Total: </strong> <span id="cx-progress-total"></span><br/>
	</div>

	<pre class="cx-logs-wrapper" id="log"></pre>
	
	<div class="cx-box">
		<h3>
			Settings:
		</h3>
		<input type="url" id="feed" placeholder="Remote Feed URL" value="<?=esc_attr(get_option('cx_promi_feed'))?>">
		<input type="number" id="batch" placeholder="Batch" value="<?=esc_attr(get_option('cx_promi_batch',5))?>">
		<button id="save-config" class="button">Save</button>
	</div>

	<div class="cx-box">
		<h3>
			Index:
		</h3>
		<button id="run-index" class="button">Run Index Sync</button> &nbsp;&nbsp;
		<button id="recheck-queue" class="button">Recheck Queue</button>
	</div>

	<div class="cx-box">
		<h3>
			On-Page Worker:
		</h3>
		<input type="number" value="4000" placeholder="Interval (ms)" id="worker-interval">
		<button id="run-worker" class="button">Run Worker</button>
		<pre class="cx-logs-wrapper" id="worker-log"></pre>
	</div>

	<div class="cx-box">
		<h3>
			Cron:
		</h3>
		<?php
		$is_paused = get_option('cx_promi_pause_cron', false);   
		if($is_paused){
		?>
		<button id="resume-cron" class="button">Resume Cron</button>
		<button id="pause-cron" class="button" disabled>Paused</button>
		<?php
		}else{
		?>
		<button id="resume-cron" class="button" disabled>Running...</button>
		<button id="pause-cron" class="button">Pause Cron</button>
		<?php
		}
		?>

	</div>
	
	
	<div class="cx-box" style="border-color:#dc3545;">
		<?php 
						   $code = rand(1000,9999);
						   set_transient('cx_delete_code', $code);
		?>
		<h3 style="color:#dc3545;">⚠️ Danger Zone</h3>
		<p>This will permanently delete ALL products and their images. This action cannot be undone.</p>

		<p><strong>Type this code to confirm:</strong> <span id="cx-delete-code"><?php echo $code; ?></span></p>

		<input type="hidden" id="cx-delete-code-hidden" value="<?php echo $code; ?>">
		<input type="text" id="cx-delete-confirm-input" placeholder="Enter 4-digit code">

		<br/><br/>
		<button id="cx-delete-products" class="button button-danger">Delete All Products</button>

		<pre class="cx-logs-wrapper" id="delete-log"></pre>
	</div>

</div>