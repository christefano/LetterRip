/* global jQuery, tinymce */
(function ($) {
	'use strict';

	const editorId = 'letterrip_newsletter_body';
	const attached = new WeakSet();

	function attachDesign(editor) {
		const layouts = document.getElementById('rn-email-layout');
		const subject = document.getElementById('rn-subject');
		const source = document.getElementById('rn-editor-designs');
		const frame = editor.iframeElement;
		const body = editor.getBody();
		if (!layouts || !subject || !source || !frame || !body || attached.has(editor)) {
			return;
		}

		attached.add(editor);
		const area = frame.parentElement;
		const header = document.createElement('div');
		const footer = document.createElement('div');
		const styles = editor.getDoc().createElement('style');
		const designs = JSON.parse(source.dataset.designs);
		const parser = new DOMParser();
		let headline;
		let placeholder;

		// Surround the editing iframe. TinyMCE saves the contents of its body only.
		area.insertBefore(header, frame);
		area.appendChild(footer);
		editor.getDoc().head.appendChild(styles);
		area.style.padding = '16px 10px';
		frame.style.margin = '0 auto';

		function displayRow(cell, container) {
			const table = cell.closest('table').cloneNode(false);
			table.style.margin = '0 auto';
			table.style.width = '100%';
			table.createTBody().appendChild(cell.parentElement.cloneNode(true));

			// TinyMCE's UI stylesheet resets the email's presentational attributes.
			for (const element of [table, ...table.querySelectorAll('[bgcolor], [width], [height], [align], [valign]')]) {
				const color = element.getAttribute('bgcolor');
				const width = element.getAttribute('width');
				const height = element.getAttribute('height');
				const align = element.getAttribute('align');
				const valign = element.getAttribute('valign');
				if (color) {
					element.style.backgroundColor = color;
				}
				if (width && !element.style.width) {
					element.style.width = width.endsWith('%') ? width : width + 'px';
				}
				if (height && !element.style.height) {
					element.style.height = height + 'px';
				}
				if (align) {
					element.style.textAlign = align;
				}
				if (valign) {
					element.style.verticalAlign = valign;
				}
			}
			for (const link of table.querySelectorAll('a')) {
				link.removeAttribute('href');
			}
			container.replaceChildren(table);
		}

		function updateSubject() {
			if (headline) {
				headline.textContent = subject.value.trim() || placeholder;
			}
		}

		function updateDesign() {
			const design = designs[layouts.value];
			const shell = parser.parseFromString(design.html, 'text/html');
			const message = shell.querySelector('.rn-body');
			const table = message.closest('table');
			const paper = table.getAttribute('bgcolor') || table.style.backgroundColor;
			const font = shell.body.style.fontFamily;

			displayRow(shell.querySelector('.rn-email-header'), header);
			displayRow(shell.querySelector('.rn-email-footer'), footer);
			headline = header.querySelector('.rn-title');
			placeholder = headline ? headline.textContent : '';
			updateSubject();

			area.style.backgroundColor = shell.body.style.backgroundColor;
			frame.style.maxWidth = table.style.maxWidth;
			styles.textContent = 'body.mce-content-body{'
				+ 'box-sizing:border-box;margin:0;min-height:100%;background:' + paper + ';'
				+ 'font:16px/1.65 ' + font + ';color:' + shell.body.style.color + ';'
				+ message.style.cssText + '}' + design.css
				+ '@media(max-width:460px){body.mce-content-body{padding-left:22px;padding-right:22px;}'
				+ 'body.mce-content-body .alignleft,body.mce-content-body .alignright{float:none;display:block;margin:0 auto 16px;}}';
		}

		layouts.addEventListener('change', updateDesign);
		subject.addEventListener('input', updateSubject);
		editor.on('remove', function () {
			layouts.removeEventListener('change', updateDesign);
			subject.removeEventListener('input', updateSubject);
			header.remove();
			footer.remove();
		});
		updateDesign();
	}

	$(document).on('tinymce-editor-init', function (event, editor) {
		if (editor.id === editorId) {
			if (editor.initialized) {
				attachDesign(editor);
			} else {
				editor.on('init', function () { attachDesign(editor); });
			}
		}
	});

	// The script can be printed after WordPress has already initialized the editor.
	const editor = window.tinymce && tinymce.get(editorId);
	if (editor && editor.initialized) {
		attachDesign(editor);
	}
})(jQuery);
