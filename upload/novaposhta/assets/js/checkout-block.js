(function () {
	'use strict';

	var el = window.wp.element.createElement;
	var useEffect = window.wp.element.useEffect;
	var useState = window.wp.element.useState;
	var registerPlugin = window.wp.plugins.registerPlugin;
	var ExperimentalOrderMeta = window.wc.blocksCheckout.ExperimentalOrderMeta;
	var settings = window.wc.wcSettings.getSetting('novaposhta_data', {});

	function selectedNovaPoshta(cart) {
		var packages = cart.shippingRates || cart.shipping_rates || [];
		return packages.some(function (pkg) {
			var rates = pkg.shipping_rates || pkg.shippingRates || [];
			return rates.some(function (rate) {
				return rate.selected && (rate.method_id || rate.methodId) === 'novaposhta';
			});
		});
	}

	function updateExtension(cityRef, departmentRef) {
		var actions = window.wp.data.dispatch('wc/store/checkout');
		if (actions && actions.setExtensionData) {
			actions.setExtensionData('novaposhta', {
				city_ref: cityRef || '',
				department_ref: departmentRef || ''
			});
		}
	}

	function SuggestionList(props) {
		if (!props.items.length) { return null; }
		var children = props.items.map(function (item) {
			return el('li', { key: item.id }, el('button', {
				type: 'button',
				onClick: function () { props.onSelect(item); }
			}, item.text));
		});
		if (props.more) {
			children.push(el('li', { key: 'np-more', className: 'np-block-more' }, el('button', {
				type: 'button',
				onClick: props.onMore
			}, settings.loadMore)));
		}
		return el('ul', { className: 'np-block-suggestions', role: 'listbox' }, children);
	}

	function NovaPoshtaFields(props) {
		var cityState = useState('');
		var cityTerm = cityState[0];
		var setCityTerm = cityState[1];
		var cityResultsState = useState([]);
		var cityResults = cityResultsState[0];
		var setCityResults = cityResultsState[1];
		var cityMoreState = useState(false);
		var cityMore = cityMoreState[0];
		var setCityMore = cityMoreState[1];
		var cityPageState = useState(1);
		var cityPage = cityPageState[0];
		var setCityPage = cityPageState[1];
		var cityRefState = useState('');
		var cityRef = cityRefState[0];
		var setCityRef = cityRefState[1];
		var departmentState = useState('');
		var departmentTerm = departmentState[0];
		var setDepartmentTerm = departmentState[1];
		var departmentsState = useState([]);
		var departments = departmentsState[0];
		var setDepartments = departmentsState[1];
		var departmentMoreState = useState(false);
		var departmentMore = departmentMoreState[0];
		var setDepartmentMore = departmentMoreState[1];
		var departmentPageState = useState(1);
		var departmentPage = departmentPageState[0];
		var setDepartmentPage = departmentPageState[1];
		var departmentRefState = useState('');
		var departmentRef = departmentRefState[0];
		var setDepartmentRef = departmentRefState[1];
		var loadingState = useState(false);
		var loading = loadingState[0];
		var setLoading = loadingState[1];

		function fetchCities(page, append, cancelled) {
			var url = settings.ajaxUrl + '?action=np_search_cities&nonce=' + encodeURIComponent(settings.nonce) + '&term=' + encodeURIComponent(cityTerm) + '&page=' + page;
			window.fetch(url).then(function (response) { return response.json(); }).then(function (data) {
				if (!cancelled()) {
					setCityResults(function (current) { return append ? current.concat(data.results || []) : (data.results || []); });
					setCityMore(!!(data.pagination && data.pagination.more));
					setCityPage(page);
				}
			});
		}

		function fetchDepartments(page, append, cancelled) {
			setLoading(true);
			var url = settings.ajaxUrl + '?action=np_get_departments&nonce=' + encodeURIComponent(settings.nonce) + '&city_ref=' + encodeURIComponent(cityRef) + '&term=' + encodeURIComponent(departmentTerm) + '&page=' + page;
			window.fetch(url).then(function (response) { return response.json(); }).then(function (data) {
				if (!cancelled()) {
					setDepartments(function (current) { return append ? current.concat(data.results || []) : (data.results || []); });
					setDepartmentMore(!!(data.pagination && data.pagination.more));
					setDepartmentPage(page);
					setLoading(false);
				}
			});
		}

		useEffect(function () {
			if (cityRef || cityTerm.length < 2) {
				setCityResults([]);
				return undefined;
			}
			var stopped = false;
			var timer = window.setTimeout(function () { fetchCities(1, false, function () { return stopped; }); }, 250);
			return function () { stopped = true; window.clearTimeout(timer); };
		}, [cityTerm, cityRef]);

		useEffect(function () {
			if (!cityRef || departmentRef) {
				setDepartments([]);
				return undefined;
			}
			var stopped = false;
			var timer = window.setTimeout(function () { fetchDepartments(1, false, function () { return stopped; }); }, 250);
			return function () { stopped = true; window.clearTimeout(timer); };
		}, [cityRef, departmentTerm, departmentRef]);

		useEffect(function () { updateExtension(cityRef, departmentRef); }, [cityRef, departmentRef]);

		if (!selectedNovaPoshta(props.cart || {})) { return null; }

		return el('div', { className: 'np-block-fields' },
			el('h3', null, settings.title),
			el('div', { className: 'np-block-field' },
				el('label', { htmlFor: 'np-block-city' }, settings.cityLabel, ' *'),
				el('input', {
					id: 'np-block-city', type: 'text', required: true, autoComplete: 'off', value: cityTerm,
					placeholder: settings.cityPlaceholder,
					onChange: function (event) {
						setCityTerm(event.target.value); setCityRef(''); setDepartmentTerm(''); setDepartmentRef('');
					}
				}),
				el(SuggestionList, {
					items: cityResults, more: cityMore,
					onSelect: function (item) {
						setCityTerm(item.text); setCityRef(item.id); setCityResults([]); setDepartmentTerm(''); setDepartmentRef('');
					},
					onMore: function () { fetchCities(cityPage + 1, true, function () { return false; }); }
				})
			),
			el('div', { className: 'np-block-field' },
				el('label', { htmlFor: 'np-block-department' }, settings.departmentLabel, ' *'),
				el('input', {
					id: 'np-block-department', type: 'text', required: true, disabled: !cityRef,
					autoComplete: 'off', value: departmentTerm,
					placeholder: loading ? settings.loading : settings.departmentPlaceholder,
					onChange: function (event) { setDepartmentTerm(event.target.value); setDepartmentRef(''); }
				}),
				el(SuggestionList, {
					items: departments, more: departmentMore,
					onSelect: function (item) { setDepartmentTerm(item.text); setDepartmentRef(item.id); setDepartments([]); },
					onMore: function () { fetchDepartments(departmentPage + 1, true, function () { return false; }); }
				})
			)
		);
	}

	registerPlugin('novaposhta-checkout', {
		render: function () { return el(ExperimentalOrderMeta, null, el(NovaPoshtaFields)); },
		scope: 'woocommerce-checkout'
	});
})();
