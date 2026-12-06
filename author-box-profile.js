/* global jQuery, wp, verbsAuthorBoxProfile */
(function ($) {
	'use strict';

	const $field = $('#verbs-author-box-portrait');
	const $choice = $field.find('input[name="verbs_author_box_portrait"]');
	const $preview = $field.find('img');
	const $remove = $field.find('[data-remove-portrait]');
	let picker;

	$field.on('click', '[data-choose-portrait]', function () {
		if (!picker) {
			picker = wp.media({
				title: verbsAuthorBoxProfile.title,
				button: { text: verbsAuthorBoxProfile.button },
				library: { type: 'image' },
				multiple: false,
			});
			picker.on('select', function () {
				const photo = picker.state().get('selection').first().toJSON();
				const thumbnail = photo.sizes && photo.sizes.thumbnail;
				$choice.val(photo.id);
				$preview.attr('src', thumbnail ? thumbnail.url : photo.url).prop('hidden', false);
				$remove.prop('hidden', false);
			});
		}
		picker.open();
	});

	$remove.on('click', function () {
		$choice.val('0');
		$preview.removeAttr('src').prop('hidden', true);
		$remove.prop('hidden', true);
		$field.find('[data-choose-portrait]').trigger('focus');
	});
})(jQuery);
