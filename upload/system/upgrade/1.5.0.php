<?php
/**
 * Upgrade to 1.5.0 (signed releases)
 *
 * fc_db_sync() adds the api_replay table before this runs. This script drops the saved answer about the latest
 * release: it was saved without the release signature, and the updater now needs it.
 *
 * It must be safe to run twice.
 */
return function (\Fcommerce\System\Engine\Registry $registry): void {
	@unlink(DIR_STORAGE . 'update/latest.json');
};
