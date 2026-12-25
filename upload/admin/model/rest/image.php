<?php
namespace Fcommerce\Admin\Model\Rest;
/**
 * Class Image
 *
 * /v1/images: pictures for products, from a file, a web address or base64 text
 *
 * @package Fcommerce\Admin\Model\Rest
 */
class Image extends Resource {
	private const ERRORS = [
		'address' => 'is not a web address the shop can use',
		'private' => 'is an address inside a private network',
		'answer'  => 'gave no picture: it did not answer, or answered with an error',
		'large'   => 'is too large: up to 15 MB and 60 megapixels',
		'type'    => 'is not a JPEG, PNG, WebP or GIF picture'
	];

	/**
	 * @param array<string, mixed> $body url, or data and name, or file (from a form), and folder
	 *
	 * @return array<string, mixed>
	 */
	public function create(array $body): array {
		$folder = $body['folder'] ?? 'products';

		if (!is_string($folder) || strlen($folder) > 128) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['folder' => 'must be a folder such as products/shoes']);
		}

		$picture = new \Fcommerce\System\Library\Picture(str_starts_with($folder, 'catalog/') ? $folder : 'catalog/' . $folder);
		$field = isset($body['file']) ? 'file' : (isset($body['data']) ? 'data' : 'url');

		try {
			$path = match ($field) {
				'file' => $this->sent((array)$body['file'], $picture),
				'data' => $this->data($body, $picture),
				'url'  => $picture->fetch(is_string($body['url'] ?? null) ? $body['url'] : '')
			};
		} catch (\RuntimeException $e) {
			if (!isset(self::ERRORS[$e->getMessage()])) {
				throw $e;
			}

			$this->fail(422, 'invalid', 'Some fields are not valid.', [$field => self::ERRORS[$e->getMessage()]]);
		}

		$size = getimagesize(DIR_IMAGE . $path) ?: [0, 0];

		return ['data' => ['path' => $path, 'url' => HTTP_CATALOG . 'image/' . implode('/', array_map('rawurlencode', explode('/', $path))), 'width' => $size[0], 'height' => $size[1], 'bytes' => (int)filesize(DIR_IMAGE . $path)]];
	}

	/**
	 * @param array<string, mixed> $file one of $_FILES
	 */
	private function sent(array $file, \Fcommerce\System\Library\Picture $picture): string {
		if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
			$this->fail(413, 'too_large', 'This file is larger than the server takes (upload_max_filesize ' . ini_get('upload_max_filesize') . ').');
		}

		if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['file' => 'did not arrive, send it again']);
		}

		return $picture->add($file['tmp_name'], (string)$file['name']);
	}

	/**
	 * @param array<string, mixed> $body
	 */
	private function data(array $body, \Fcommerce\System\Library\Picture $picture): string {
		$data = is_string($body['data']) ? base64_decode((string)preg_replace('#^data:image/[a-z+]+;base64,#', '', $body['data']), true) : false;

		if (!$data) {
			$this->fail(422, 'invalid', 'Some fields are not valid.', ['data' => 'must be base64']);
		}

		$file = (string)tempnam(sys_get_temp_dir(), 'fcp');

		try {
			file_put_contents($file, $data);

			return $picture->add($file, is_string($body['name'] ?? null) ? $body['name'] : 'picture');
		} finally {
			if (is_file($file)) {
				unlink($file);
			}
		}
	}
}
