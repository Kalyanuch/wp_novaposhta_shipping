(function ($) {
	'use strict';

	var $city;
	var $department;

	function isNovaPoshtaSelected() {
		var method = $('input[name^="shipping_method"]:checked').val() || $('input[name^="shipping_method"]').val() || '';
		return method === 'novaposhta' || method.indexOf('novaposhta:') === 0;
	}

	function initializeCity() {
		$city = $('#np_city_ref');
		if (!$city.length || $city.hasClass('select2-hidden-accessible')) { return; }
		$city.selectWoo({
			width: '100%',
			placeholder: npCheckout.cityPlaceholder,
			allowClear: true,
			minimumInputLength: 2,
			ajax: {
				url: npCheckout.ajaxUrl,
				dataType: 'json',
				delay: 250,
				data: function (params) {
					return {
						action: 'np_search_cities',
						nonce: npCheckout.nonce,
						term: params.term || '',
						page: params.page || 1
					};
				},
				processResults: function (data) { return data; },
				cache: true
			},
			language: { noResults: function () { return npCheckout.noResults; } }
		});
	}

	function initializeDepartment() {
		$department = $('#np_department_ref');
		if (!$department.length || $department.hasClass('select2-hidden-accessible')) { return; }
		$department.selectWoo({
			width: '100%',
			placeholder: npCheckout.departmentPlaceholder,
			allowClear: true,
			ajax: {
				url: npCheckout.ajaxUrl,
				dataType: 'json',
				delay: 250,
				data: function (params) {
					return {
						action: 'np_get_departments',
						nonce: npCheckout.nonce,
						city_ref: $('#np_city_ref').val() || '',
						term: params.term || '',
						page: params.page || 1
					};
				},
				processResults: function (data) { return data; },
				cache: true
			},
			language: { noResults: function () { return npCheckout.noResults; } }
		});
	}

	function toggleFields() {
		$('#novaposhta_checkout_fields').toggle(isNovaPoshtaSelected());
	}

	function init() {
		initializeCity();
		initializeDepartment();
		toggleFields();
	}

	$(document.body).on('change', '#np_city_ref', function () {
		$department = $('#np_department_ref');
		if ($department.hasClass('select2-hidden-accessible')) { $department.selectWoo('destroy'); }
		$department.empty().val(null).prop('disabled', !this.value);
		initializeDepartment();
	});

	$(document.body).on('change', 'input[name^="shipping_method"]', toggleFields);
	$(document.body).on('updated_checkout', init);
	$(init);
})(jQuery);
