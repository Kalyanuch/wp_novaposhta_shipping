(function ($) {
	'use strict';

	function format(template, values) {
		return template.replace(/%(\d+)\$[ds]/g, function (match, position) {
			return values[parseInt(position, 10) - 1];
		}).replace('%s', values[0]);
	}

	function request(action, data) {
		return $.ajax({
			url: npAdmin.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: $.extend({ action: action, nonce: npAdmin.nonce }, data)
		});
	}

	function showNotice(kind, message) {
		var $notice = $('#np-sync-notice');
		$notice.removeClass('notice-success notice-error notice-info').addClass('notice-' + kind);
		$notice.find('p').text(message);
		$notice.prop('hidden', false);
	}

	function errorMessage(xhr) {
		if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
			return xhr.responseJSON.data.message;
		}
		return xhr.statusText || 'Unknown error';
	}

	function setRunning($card, running, message) {
		var $button = $card.find('.np-sync-button');
		var original = $button.data('original-label') || $button.text();
		$button.data('original-label', original).prop('disabled', running).text(running ? npAdmin.buttonBusy : original);
		$card.find('.np-progress').prop('hidden', !running);
		$card.find('.spinner').toggleClass('is-active', running);
		if (message) {
			$card.find('.np-progress-text').text(message);
		}
	}

	function updateCard($card, result) {
		$card.find('.np-record-count span').text(Number(result.stored).toLocaleString());
		$card.find('.np-last-result').html(
			'<p><strong>Last update:</strong> ' + $('<div>').text(result.completed).html() + '</p>' +
			'<p class="np-statistics">' + format(npAdmin.complete, [result.received, result.updated, result.new]) + '</p>'
		);
		$card.find('.np-previous-error').remove();
	}

	function processBatch($card, type, jobId) {
		request('novaposhta_process_sync', { type: type, job_id: jobId }).done(function (response) {
			var result = response.data;
			if (result.done) {
				var message = format(npAdmin.complete, [result.received, result.updated, result.new]);
				setRunning($card, false, message);
				updateCard($card, result);
				showNotice('success', message);
				return;
			}

			setRunning($card, true, format(npAdmin.processing, [result.page, result.received, result.updated, result.new]));
			window.setTimeout(function () { processBatch($card, type, jobId); }, 1200);
		}).fail(function (xhr) {
			var message = format(npAdmin.retry, [errorMessage(xhr)]);
			setRunning($card, false, message);
			$card.find('.np-progress').prop('hidden', false);
			showNotice('error', message);
		});
	}

	$('.np-sync-button').on('click', function () {
		var $card = $(this).closest('.np-directory-card');
		var type = $(this).data('type');
		setRunning($card, true, npAdmin.starting);
		showNotice('info', npAdmin.starting);

		request('novaposhta_start_sync', { type: type }).done(function (response) {
			processBatch($card, type, response.data.job_id);
		}).fail(function (xhr) {
			var message = format(npAdmin.retry, [errorMessage(xhr)]);
			setRunning($card, false, message);
			$card.find('.np-progress').prop('hidden', false);
			showNotice('error', message);
		});
	});
})(jQuery);
