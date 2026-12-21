CKEDITOR.plugins.add('fcommerce', {
	init: function(editor) {
		editor.addCommand('f-commerce', {
			exec: function(editor) {
				$('#modal-image').remove();

				$.ajax({
					url: 'index.php?route=common/filemanager&user_token=' + getURLVar('user_token') + '&ckeditor=' + editor.name,
					dataType: 'html',
					success: function(html) {
						$('body').append(html);

						$('#modal-image').modal('show');
					}
				});
			}
		});

		editor.ui.addButton('f-commerce', {
			label: 'Image manager',
			command: 'f-commerce',
			icon: this.path + 'images/icon.png'
		});
	}
});
