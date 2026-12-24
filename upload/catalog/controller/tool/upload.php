<?php
namespace Fcommerce\Catalog\Controller\Tool;
/**
 * Class Upload
 *
 * @package Fcommerce\Catalog\Controller\Tool
 */
class Upload extends \Fcommerce\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('tool/upload');

		$json = [];

		if (!isset($this->request->get['upload_token']) || !isset($this->session->data['upload_token']) || !hash_equals((string)$this->session->data['upload_token'], (string)$this->request->get['upload_token'])) {
			$json['error'] = $this->language->get('error_token');
		}

		$upload = $this->request->files['file'] ?? [];
		$error = is_scalar($upload['error'] ?? null) ? (int)$upload['error'] : UPLOAD_ERR_NO_FILE;

		// With an error there is no file to look at
		if (!$json && $error != UPLOAD_ERR_OK) {
			$json['error'] = $this->language->get($error == UPLOAD_ERR_NO_FILE ? 'error_upload' : 'error_upload_' . $error);
		}

		if (!$json) {
			if (!empty($upload['name']) && is_file($upload['tmp_name'])) {
				// Sanitize the filename
				$filename = basename(preg_replace('/[^a-zA-Z0-9\.\-\s+]/', '', html_entity_decode($upload['name'], ENT_QUOTES, 'UTF-8')));

				// Validate the filename length
				if (!fc_validate_length($filename, 3, 64)) {
					$json['error'] = $this->language->get('error_filename');
				}

				// Allowed file extension types
				$allowed = [];

				$extension_allowed = preg_replace('~\r?\n~', "\n", $this->config->get('config_file_ext_allowed'));

				$filetypes = explode("\n", $extension_allowed);

				foreach ($filetypes as $filetype) {
					$allowed[] = trim($filetype);
				}

				if (!in_array(strtolower(substr(strrchr($filename, '.'), 1)), $allowed)) {
					$json['error'] = $this->language->get('error_file_type');
				}

				// Allowed file mime types
				$allowed = [];

				$mime_allowed = preg_replace('~\r?\n~', "\n", $this->config->get('config_file_mime_allowed'));

				$filetypes = explode("\n", $mime_allowed);

				foreach ($filetypes as $filetype) {
					$allowed[] = trim($filetype);
				}

				if (!in_array($upload['type'], $allowed) || fc_upload_denied($filename, $upload['tmp_name'])) {
					$json['error'] = $this->language->get('error_file_type');
				}

				// The page checks the size too, but only in the browser
				$limit = (int)$this->config->get('config_file_max_size');

				if ($limit && filesize($upload['tmp_name']) > $limit * 1024 * 1024) {
					$json['error'] = sprintf($this->language->get('error_upload_size'), $limit);
				}
			} else {
				$json['error'] = $this->language->get('error_upload');
			}
		}

		// Anyone can send files here, so one visitor may not fill the disk
		if (!$json && !fc_rate_limit($this->cache, 'upload.' . fc_get_ip(), 60, 3600)) {
			$json['error'] = $this->language->get('error_limit');
		}

		if (!$json) {
			$file = $filename . '.' . fc_token(32);

			move_uploaded_file($upload['tmp_name'], DIR_UPLOAD . $file);

			// Hide the uploaded file name, so people cannot link to it directly.
			$this->load->model('tool/upload');

			$json['code'] = $this->model_tool_upload->addUpload($filename, $file);

			$json['success'] = $this->language->get('text_upload');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
