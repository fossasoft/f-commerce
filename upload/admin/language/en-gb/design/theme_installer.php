<?php
// Heading
$_['heading_title']          = 'Themes';

// Text
$_['text_intro']             = 'A theme changes how your store looks. Add a theme from GitHub or upload its package (.fcmod.zip), then choose it for a store. Colours, corners and fonts of any theme can be changed in the Theme Builder.';
$_['text_upload']            = 'Upload theme';
$_['text_docs']              = 'How to make a theme';
$_['text_customize']         = 'Customize';
$_['text_settings']          = 'Settings';
$_['text_remove']            = 'Remove';
$_['text_use']               = 'Use in %s';
$_['text_use_store']         = 'Use theme';
$_['text_active']            = 'In use';
$_['text_active_in']         = 'In use in: %s';
$_['text_builtin']           = 'Built in';
$_['text_by']                = 'by %s';
$_['text_templates']         = 'Own templates: %s';
$_['text_no_templates']      = 'Default templates';
$_['text_stylesheet']        = 'Own stylesheet';
$_['text_preview']           = 'View store';
$_['text_installed']         = 'Success: %s is installed. Choose it for a store to use it.';
$_['text_updated']           = 'Success: the theme is updated to version %s.';
$_['text_activated']         = 'Success: the store now uses this theme.';
$_['text_removed']           = 'Success: the theme is removed.';
$_['text_confirm_remove']    = 'Remove this theme and its files?';
$_['text_uploading']         = 'Uploading...';

// Error
$_['error_permission']       = 'Warning: You do not have permission to change themes!';
$_['error_upload']           = 'The file could not be uploaded.';
$_['error_upload_size']      = 'The file is larger than the %s that the server accepts.';
$_['error_file_type']        = 'Choose a theme package: a file named like my_theme.fcmod.zip, in lower case letters, digits and _.';
$_['error_unzip']            = 'The file is not a zip file.';
$_['error_install']          = 'The package has no install.json.';
$_['error_path']             = 'The package holds an unsafe file path.';
$_['error_not_theme']        = 'The package holds no theme: it needs admin/controller/theme/&lt;code&gt;.php.';
$_['error_code']             = 'install.json says the package is %s: name the file the same.';
$_['error_directory_exists'] = 'The folder extension/%s is already there. Remove it, or install the package from Extensions > Installer.';
$_['error_theme']            = 'That theme is not installed.';
$_['error_store']            = 'That store does not exist.';
$_['error_builtin']          = 'The built-in theme cannot be removed.';
$_['error_active']           = 'A store uses this theme. Choose another theme for it first.';
$_['error_other']            = 'The package also holds %s other installed extensions. Uninstall them first, or remove the package from Extensions > Installer.';

// GitHub
$_['text_github'] = 'Add from GitHub';
$_['text_check'] = 'Check for updates';
$_['text_update'] = 'Update to %s';
$_['text_update_needs'] = 'Version %s is out, but it needs f-commerce %s or newer. Update the shop first.';
$_['text_no_updates'] = 'No newer versions were found.';
$_['text_release_notes'] = 'Release notes';
$_['text_confirm_update'] = 'Update this theme? Its files are backed up first and its settings are kept.';
$_['text_auto_update'] = 'Apply new versions automatically';
$_['entry_github'] = 'Repository or release URL';
$_['button_install_theme'] = 'Install';
$_['help_github'] = 'The repository must have a published release with a .fcmod.zip file.';
$_['help_auto_update'] = 'Requires the scheduled command php fc package auto-update on your server.';
$_['error_github'] = 'Use a GitHub repository or release URL.';
$_['error_exists'] = 'This theme is already in the shop. Update it on its card, or see Extensions > Installer.';
$_['error_not_theme_github'] = 'That package holds no theme. Install it from Extensions > Installer.';
$_['error_request'] = 'The request failed. Try again.';
