<?php
namespace Fcommerce\System\Cli;
/**
 * Class Command
 *
 * A group of commands, such as "user". Each public method named in describe() is a subcommand: "php fc user list"
 * calls list(). Arguments are in $this->args, options (--name=value, --flag) in $this->option.
 *
 * @package Fcommerce\System\Cli
 */
abstract class Command {
	/**
	 * @var Kernel|null started on first use, so help and errors in the arguments need no database
	 */
	private ?Kernel $kernel = null;

	/**
	 * @param Application          $app
	 * @param array<int, string>   $args
	 * @param array<string, mixed> $option
	 */
	public function __construct(protected Application $app, protected array $args, protected array $option) {
	}

	/**
	 * What the group does and its subcommands: name => [summary, usage, [option => help]]
	 *
	 * @return array{summary: string, commands: array<string, array{0: string, 1?: string, 2?: array<string, string>}>}
	 */
	abstract public static function describe(): array;

	protected function kernel(): Kernel {
		if (!$this->kernel) {
			$this->kernel = $this->app->kernel();
		}

		return $this->kernel;
	}

	/**
	 * Stop unless the admin user the command runs as (--user) has this right
	 */
	protected function can(string $type, string $route): void {
		if (!$this->kernel()->registry->get('user')->hasPermission($type, $route)) {
			throw new Error('The admin user this command runs as may not ' . ($type == 'modify' ? 'change' : 'see') . ' ' . $route . '. Choose another with --user.');
		}
	}

	protected function out(): Output {
		return $this->app->output;
	}

	/**
	 * Argument number $n (from 0), or an error naming what is missing
	 */
	protected function arg(int $n, string $name): string {
		if (!isset($this->args[$n]) || $this->args[$n] === '') {
			throw new Error('Missing <' . $name . '>. See: php fc help ' . $this->app->group . ' ' . $this->app->command);
		}

		return $this->args[$n];
	}

	protected function option(string $name, mixed $default = null): mixed {
		return $this->option[$name] ?? $default;
	}

	protected function flag(string $name): bool {
		$value = $this->option[$name] ?? false;

		return $value === true || in_array(strtolower((string)$value), ['1', 'true', 'yes', 'on'], true);
	}

	protected function yes(): bool {
		return $this->flag('yes');
	}

	/**
	 * The --fields option as a list
	 *
	 * @param array<int, string> $default
	 *
	 * @return array<int, string>
	 */
	protected function fields(array $default = []): array {
		$fields = (string)$this->option('fields', '');

		return $fields !== '' ? array_values(array_filter(array_map('trim', explode(',', $fields)))) : $default;
	}

	/**
	 * Read a file given on the command line, "-" for standard input
	 */
	protected function readFile(string $path): string {
		if ($path === '-') {
			return (string)stream_get_contents(STDIN);
		}

		$path = $this->app->path($path);

		if (!is_file($path) || !is_readable($path)) {
			throw new Error('Cannot read ' . $path . '.');
		}

		return (string)file_get_contents($path);
	}

	/**
	 * JSON from --json=<file or ->, or from --<field>=<value> options
	 *
	 * @param array<int, string> $fields options that may be given one by one
	 *
	 * @return array<string, mixed>
	 */
	protected function body(array $fields = []): array {
		$body = [];

		if ($this->option('json') !== null) {
			$body = json_decode($this->readFile((string)$this->option('json')), true);

			if (!is_array($body)) {
				throw new Error('--json must name a file with a JSON object, or - for standard input.');
			}
		}

		foreach ($fields as $field) {
			// --contents-unit is the same as --contents_unit
			$value = $this->option[$field] ?? $this->option[str_replace('_', '-', $field)] ?? true;

			if ($value !== true) {
				$body[$field] = $value;
			}
		}

		return $body;
	}

	/**
	 * Copy a local file to the temp folder, where the admin's upload code expects a new upload to be
	 *
	 * @return array<string, mixed> like an entry of $_FILES
	 */
	protected function upload(string $path, string $name = ''): array {
		$path = $this->app->path($path);

		if (!is_file($path) || !is_readable($path)) {
			throw new Error('Cannot read ' . $path . '.');
		}

		$temp = tempnam(sys_get_temp_dir(), 'fc');

		if ($temp === false || !copy($path, $temp)) {
			throw new Error('Cannot copy ' . $path . ' to the temp folder.');
		}

		register_shutdown_function(static function() use ($temp): void {
			if (is_file($temp)) {
				@unlink($temp);
			}
		});

		return [
			'name'     => $name !== '' ? $name : basename($path),
			'type'     => 'application/octet-stream',
			'tmp_name' => $temp,
			'error'    => UPLOAD_ERR_OK,
			'size'     => filesize($temp)
		];
	}
}
