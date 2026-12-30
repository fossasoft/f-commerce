<?php
// Heading
$_['heading_title']          = 'Extension Installer';

// Text
$_['text_upload']            = 'Success: The extension has been uploaded!';
$_['text_success']           = 'Success: You have modified extensions!';
$_['text_progress']          = 'Install Progress';
$_['text_installed']         = 'Installed Extensions';
$_['text_info']              = 'Extension Information';
$_['text_install']           = 'Installing files %s to %s of %s';

// Column
$_['column_image']           = 'Image';
$_['column_name']            = 'Extension Name';
$_['column_version']         = 'Version';
$_['column_date_added']      = 'Date Added';
$_['column_action']          = 'Action';

// Entry
$_['entry_progress']         = 'Progress';
$_['entry_name']             = 'Extension Name';
$_['entry_description']      = 'Description';
$_['entry_code']             = 'Code';

// Error
$_['error_permission']       = 'Warning: You do not have permission to modify extensions!';
$_['error_install']          = 'Warning: Could not find install.json!';
$_['error_default']          = 'Default extension could not be uninstalled or deleted!';
$_['error_extension']        = 'Installed extension could not be found!';
$_['error_installed']        = 'Extension already installed!';
$_['error_uninstall']        = 'There are %s extensions that need to be uninstalled before this extension can be safely removed!';
$_['error_name']             = 'Name must be between 3 and 128 characters!';
$_['error_version']          = 'Version must be between 3 and 128 characters!';
$_['error_author']           = 'Author must be between 3 and 128 characters!';
$_['error_filename']         = 'Filename must be between 3 and 128 characters!';
$_['error_file']             = 'Install file %s could not be found!';
$_['error_file_exists']      = 'File already exist!';
$_['error_file_type']        = 'Invalid file type!';
$_['error_directory']        = 'Install directory %s could not be found!';
$_['error_directory_exists'] = 'Path %s already exists!';
$_['error_unzip']            = 'Zip file could not be opened!';
$_['error_upload']           = 'File could not be uploaded!';
$_['error_unknown']          = 'An unknown error occurred!';

// Zip errors
$_['zip_error_exists']       = 'File already exists!';
$_['zip_error_incons']       = 'Zip archive inconsistent!';
$_['zip_error_inval']        = 'Invalid argument!';
$_['zip_error_memory']       = 'Memory allocation failure!';
$_['zip_error_noent']        = 'No such file!';
$_['zip_error_nozip']        = 'Not a zip archive!';
$_['zip_error_open']         = 'Can not open file!';
$_['zip_error_read']         = 'Read error!';
$_['zip_error_seek']         = 'Seek error!';

// Updates
$_['column_updates'] = 'Updates';
$_['text_core_updates'] = 'Updates with f-commerce';
$_['button_check_update'] = 'Check';
$_['text_set_source'] = 'Set update source';
$_['entry_source'] = 'Update source';
$_['help_source'] = 'github:owner/repository for GitHub releases, or the https address of a JSON file with version, download and sha256. Empty: update by uploading a newer package.';
$_['text_updated'] = 'Success: The extension is updated to version %s. Its settings were kept.';
$_['text_refresh'] = 'Refresh Extensions > Modifications to apply its changes.';
$_['error_curl'] = 'Update checks need the PHP curl extension.';
$_['error_no_source'] = 'This extension has no update source.';
$_['text_update_available'] = 'Version %s is available.';
$_['error_no_checksum'] = 'It has no SHA-256 checksum, so it cannot be installed from here.';
$_['text_update_none'] = 'Up to date (%s).';
$_['error_source'] = 'Use github:owner/repository or an https address.';
$_['text_source_saved'] = 'Success: The update source is saved.';
$_['text_release_notes'] = 'Release notes';
$_['button_update_extension'] = 'Update to';
$_['text_update_confirm'] = 'Update this extension? Its files are backed up first and its settings are kept.';

// GitHub
$_['text_github'] = 'Package downloaded and verified. Installing its files…';
$_['error_github_url'] = 'Use a GitHub repository or release URL.';
$_['error_github_release'] = 'That GitHub release could not be read.';
$_['error_github_asset'] = 'The release has no matching .fcmod.zip file. If the repository publishes more than one package, paste the release download URL of the package.';
$_['error_github_checksum'] = 'The release has no SHA-256 checksum, so it cannot be installed from here.';
$_['error_github_size'] = 'The download is larger than this shop allows.';
$_['error_github_identity'] = 'The package name does not match its install.json.';
$_['error_github_unsafe'] = 'The download holds an unsafe path.';
$_['error_github_private'] = 'GitHub has no such repository, or it has no published release. If the repository is private, connect GitHub first.';
$_['error_github_no_access'] = 'The connected GitHub account finds no such repository, or it has no published release. Check that the connection can read this repository.';
$_['error_github_ended'] = 'GitHub no longer accepts the connection. Check it under Private repositories.';
$_['error_github_limit'] = 'GitHub allows no more requests from this server for now. Try again in an hour, or connect GitHub.';

// Compatibility
$_['text_compatible'] = 'Works with';
$_['text_compatible_min'] = 'Needs f-commerce %s or newer';
$_['text_compatible_tested'] = 'Tested up to f-commerce %s';
$_['text_compatible_old'] = 'This shop has a newer main version. Check the pages this extension works on, and look for an update of it.';
$_['text_compatible_unknown'] = 'The extension does not say which f-commerce versions it was tested with.';
$_['text_update_needs'] = 'Version %s is out, but it needs f-commerce %s or newer. Update the shop first.';
$_['error_needs'] = 'This package needs f-commerce %s or newer. This shop has %s. Update the shop first.';
