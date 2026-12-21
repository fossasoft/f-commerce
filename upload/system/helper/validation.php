<?php
/**
 * Validate Length
 *
 * @param string $string
 * @param int    $minimum
 * @param int    $maximum
 *
 * @return bool
 */
function fc_validate_length(string $string, int $minimum, int $maximum): bool {
	return fc_strlen(trim($string)) >= $minimum && fc_strlen(trim($string)) <= $maximum;
}

/**
 * Validate Email
 *
 * @param string $email The email to validate
 *
 * @return bool
 */
function fc_validate_email(string $email): bool {
	if (fc_strlen($email) > 96) {
		return false;
	}

	return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate Regular Expression
 *
 * @param string $string  The string to validate
 * @param string $pattern The regular expression pattern
 *
 * @return bool
 */
function fc_validate_regex(string $string, string $pattern): bool {
	$option = ['regexp' => html_entity_decode($pattern, ENT_QUOTES, 'UTF-8')];

	return filter_var($string, FILTER_VALIDATE_REGEXP, ['options' => $option]) !== false;
}

/**
 * Validate IP
 *
 * @param string $ip
 *
 * @return bool
 */
function fc_validate_ip(string $ip): bool {
	return (bool)filter_var($ip, FILTER_VALIDATE_IP);
}

/**
 * Validate Filename
 *
 * @param string $filename
 *
 * @return bool
 */
function fc_validate_filename(string $filename): bool {
	return !preg_match('/[^a-zA-Z\p{Cyrillic}0-9\.\-\_]+/u', $filename);
}

/**
 * Validate URL
 *
 * @param string $url
 *
 * @return bool
 */
function fc_validate_url(string $url): bool {
	return (bool)filter_var($url, FILTER_VALIDATE_URL);
}

/**
 * Validate SEO URL
 *
 * @param string $keyword
 *
 * @return bool
 */
function fc_validate_path(string $keyword): bool {
	return !preg_match('/[^\p{Latin}\p{Cyrillic}\p{Greek}0-9\/\-\_]+/u', $keyword);
}
