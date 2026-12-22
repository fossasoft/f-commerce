<?php
namespace Fcommerce\System\Library\Template;
/**
 * Class Twig
 *
 * @package Fcommerce\System\Library\Template
 */
class Twig {
	/**
	 * @var string
	 */
	protected string $root;
	/**
	 * @var \Twig\Loader\FilesystemLoader
	 */
	protected \Twig\Loader\FilesystemLoader $loader;
	/**
	 * @var string
	 */
	protected string $directory;
	/**
	 * @var array<string, string>
	 */
	protected array $path = [];
	/**
	 * @var ?\Twig\Environment one for all templates that are files
	 */
	protected ?\Twig\Environment $twig = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		// Unfortunately, we have to set the web root directory as the base since Twig confuses which template cache to use.
		$this->root = substr(DIR_FCOMMERCE, 0, -1);

		// We have to add the C directory as the base directory because twig can only accept the first namespace/,
		// rather than a multiple namespace system, which took me less than a minute to write. If symphony is like
		// this, then I have no idea why people use the framework.
		$this->loader = new \Twig\Loader\FilesystemLoader('./', $this->root);
	}

	/**
	 * Add Path
	 *
	 * @param string $namespace
	 * @param string $directory
	 *
	 * @return void
	 */
	public function addPath(string $namespace, string $directory = ''): void {
		if (!$directory) {
			$this->directory = $namespace;
			$this->loader->setPaths([$namespace], 'application');
		} else {
			$this->path[$namespace] = $directory;
		}
	}

	/**
	 * Render
	 *
	 * @param string               $filename
	 * @param array<string, mixed> $data
	 * @param string               $code
	 *
	 * @return string
	 */
	public function render(string $filename, array $data = [], string $code = ''): string {
		$file = $this->directory . $filename . '.twig';

		/*
		 * FYI: To all the Twig lovers out there!
		 * The Twig syntax is good, but the implementation and the available methods is a joke!
		 *
		 * All the Symfony developer has done is create a garbage framework by putting 3rd party scripts into DI containers.
		 * The Twig syntax, he ripped it off from Jinja and Django templates then did a garbage implementation!
		 *
		 * The fact that this system cache is just compiling php into more php code instead of html, is a disgrace!
		 */

		$namespace = '';

		$parts = explode('/', $filename);

		foreach ($parts as $part) {
			if (!$namespace) {
				$namespace .= $part;
			} else {
				$namespace .= '/' . $part;
			}

			if (isset($this->path[$namespace])) {
				$file = $this->path[$namespace] . substr($filename, strlen($namespace) + 1) . '.twig';
			}
		}

		// We have to remove the root web directory.
		$file = substr($file, strlen($this->root) + 1);

		if ($code) {
			// render from modified template code
			$loader = new \Twig\Loader\ArrayLoader([$file => $code]);
		} else {
			$loader = $this->loader;
		}

		try {
			// Initialize Twig environment
			$config = [
				'charset'          => 'utf-8',
				'autoescape'       => false,
				'debug'            => false,
				'strict_variables' => false,
				'auto_reload'      => true,
				'cache'            => DIR_CACHE . 'template/'
			];

			if (!$code) {
				$this->twig ??= new \Twig\Environment($loader, $config);

				return $this->twig->render($file, $data);
			}

			$twig = new \Twig\Environment($loader, $config);

			// Template code from the database (Design > Theme Editor) or from an event runs in the sandbox:
			// only these tags, filters and functions, and no methods or properties of objects.
			$twig->addExtension(new \Twig\Extension\SandboxExtension(self::policy(), true));

			return $twig->render($file, $data);
		} catch (\Twig\Sandbox\SecurityError $e) {
			throw new \Exception('Error: Template ' . $filename . ' uses something that is not allowed in edited templates: ' . $e->getRawMessage());
		} catch (\Twig\Error\SyntaxError $e) {
			throw new \Exception('Error: Could not load template ' . $filename . '!');
		}
	}

	/**
	 * What edited templates may use
	 *
	 * @return \Twig\Sandbox\SecurityPolicy
	 */
	public static function policy(): \Twig\Sandbox\SecurityPolicy {
		return new \Twig\Sandbox\SecurityPolicy(
			['if', 'for', 'set', 'apply', 'with', 'macro', 'import', 'from', 'block', 'verbatim', 'spaceless'],
			['abs', 'batch', 'capitalize', 'date', 'default', 'e', 'escape', 'first', 'format', 'join', 'json_encode', 'keys', 'last', 'length', 'lower', 'merge', 'nl2br', 'number_format', 'raw', 'replace', 'reverse', 'round', 'slice', 'split', 'striptags', 'title', 'trim', 'upper', 'url_encode'],
			[],
			[],
			['attribute', 'cycle', 'date', 'max', 'min', 'random', 'range']
		);
	}

	/**
	 * Check template code before it is saved
	 *
	 * @param string $code
	 *
	 * @return string '' when the code is allowed, or what is wrong
	 */
	public static function check(string $code): string {
		$twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['check' => $code]), ['autoescape' => false, 'cache' => false]);

		$twig->addExtension(new \Twig\Extension\SandboxExtension(self::policy(), true));

		// Newer Twig versions run the sandbox check when the template renders, so render it with no data.
		// The check comes before any output, and a sandboxed template cannot do anything else.
		try {
			$twig->render('check', []);
		} catch (\Twig\Sandbox\SecurityError $e) {
			return $e->getRawMessage();
		} catch (\Twig\Error\SyntaxError $e) {
			return $e->getRawMessage();
		} catch (\Throwable $e) {
			// Errors that come from missing data are fine: the real page has the data
		}

		return '';
	}
}
