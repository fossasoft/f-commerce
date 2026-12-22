<?php
/**
 * @package		f-commerce
 *
 * @author		Daniel Kerr
 * @copyright	Copyright (c) 2005 - 2017, OpenCart, Ltd. (https://www.opencart.com/)
 * @license		https://opensource.org/licenses/GPL-3.0
 *
 */
namespace Fcommerce\System\Library;
/**
 * Class Document
 */
class Document {
	/**
	 * @var string
	 */
	private string $title = '';
	/**
	 * @var string
	 */
	private string $description = '';
	/**
	 * @var string
	 */
	private string $keywords = '';
	/**
	 * @var array<string, array<string, string>>
	 */
	private array $links = [];
	/**
	 * @var array<string, array<string, string>>
	 */
	private array $styles = [];
	/**
	 * @var array<string, array<string, array<string, string>>>
	 */
	private array $scripts = [];
	/**
	 * @var array<string, string>
	 */
	private array $meta = [];
	/**
	 * @var string
	 */
	private string $robots = '';
	/**
	 * @var string
	 */
	private string $image = '';
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas = [];
	/**
	 * @var array<int, array<string, mixed>>
	 */
	private array $events = [];

	/**
	 * Set Title
	 *
	 * @param string $title
	 *
	 * @return void
	 */
	public function setTitle(string $title): void {
		$this->title = $title;
	}

	/**
	 * Get Title
	 *
	 * @return string
	 */
	public function getTitle(): string {
		return $this->title;
	}

	/**
	 * Set Description
	 *
	 * @param string $description
	 *
	 * @return void
	 */
	public function setDescription(string $description): void {
		$this->description = $description;
	}

	/**
	 * Get Description
	 *
	 * @return string
	 */
	public function getDescription(): string {
		return $this->description;
	}

	/**
	 * Set Keywords
	 *
	 * @param string $keywords
	 */
	public function setKeywords(string $keywords): void {
		$this->keywords = $keywords;
	}

	/**
	 * Get Keywords
	 *
	 * @return string
	 */
	public function getKeywords(): string {
		return $this->keywords;
	}

	/**
	 * Add Link
	 *
	 * @param string $href
	 * @param string $rel
	 *
	 * @return void
	 */
	public function addLink(string $href, string $rel): void {
		$this->links[$href] = [
			'href' => $href,
			'rel'  => $rel
		];
	}

	/**
	 * Get Links
	 *
	 * @return array<string, array<string, string>>
	 */
	public function getLinks(): array {
		return $this->links;
	}

	/**
	 * Add Style
	 *
	 * @param string $href
	 * @param string $rel
	 * @param string $media
	 *
	 * @return void
	 */
	public function addStyle(string $href, string $rel = 'stylesheet', string $media = 'screen'): void {
		$this->styles[$href] = [
			'href'  => $href,
			'rel'   => $rel,
			'media' => $media
		];
	}

	/**
	 * Get Styles
	 *
	 * @return array<string, array<string, string>>
	 */
	public function getStyles(): array {
		return $this->styles;
	}

	/**
	 * Add Script
	 *
	 * @param string $href
	 * @param string $position
	 *
	 * @return void
	 */
	public function addScript(string $href, string $position = 'header'): void {
		$this->scripts[$position][$href] = ['href' => $href];
	}

	/**
	 * Get Scripts
	 *
	 * @param string $position
	 *
	 * @return array<string, array<string, string>>
	 */
	public function getScripts(string $position = 'header'): array {
		if (isset($this->scripts[$position])) {
			return $this->scripts[$position];
		} else {
			return [];
		}
	}

	/**
	 * Add Meta
	 *
	 * @param string $meta
	 *
	 * @return void
	 */
	public function addMeta(string $meta): void {
		$this->meta[$meta] = $meta;
	}

	/**
	 * Get Meta
	 *
	 * @return array<string, string>
	 */
	public function getMeta() {
		return $this->meta;
	}

	/**
	 * Set Robots
	 *
	 * What search engines may do with this page, such as "noindex, follow"
	 *
	 * @param string $robots
	 *
	 * @return void
	 */
	public function setRobots(string $robots): void {
		$this->robots = $robots;
	}

	/**
	 * Get Robots
	 *
	 * @return string
	 */
	public function getRobots(): string {
		return $this->robots;
	}

	/**
	 * Set Image
	 *
	 * The picture that social networks show for this page
	 *
	 * @param string $image full address
	 *
	 * @return void
	 */
	public function setImage(string $image): void {
		$this->image = $image;
	}

	/**
	 * Get Image
	 *
	 * @return string
	 */
	public function getImage(): string {
		return $this->image;
	}

	/**
	 * Add Schema
	 *
	 * Structured data (schema.org) for this page. A second one with the same key replaces the first.
	 *
	 * @param string               $key
	 * @param array<string, mixed> $schema
	 *
	 * @return void
	 */
	public function addSchema(string $key, array $schema): void {
		$this->schemas[$key] = $schema;
	}

	/**
	 * Get Schemas
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function getSchemas(): array {
		return $this->schemas;
	}

	/**
	 * Add Event
	 *
	 * Something the visitor did, for analytics extensions. Make it with the Tracking library.
	 *
	 * @param array<string, mixed> $event
	 *
	 * @return void
	 */
	public function addEvent(array $event): void {
		if ($event) {
			$this->events[] = $event;
		}
	}

	/**
	 * Get Events
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function getEvents(): array {
		return $this->events;
	}
}
