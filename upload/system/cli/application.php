<?php
namespace Fcommerce\System\Cli;
/**
 * Class Application
 *
 * php fc <group> <command> [arguments] [--options]
 *
 * Reads the command line, starts the shop when a command needs it, runs the command and turns problems into
 * "Error: ..." and exit code 1.
 *
 * @package Fcommerce\System\Cli
 */
class Application {
	/**
	 * Command groups and their classes, in the order help lists them
	 */
	public const GROUPS = [
		'core'           => Command\Core::class,
		'db'             => Command\Db::class,
		'cache'          => Command\Cache::class,
		'maintenance'    => Command\Maintenance::class,
		'cron'           => Command\Cron::class,
		'setting'        => Command\Setting::class,
		'feature'        => Command\Feature::class,
		'search-replace' => Command\SearchReplace::class,
		'user'           => Command\User::class,
		'captcha'        => Command\Captcha::class,
		'extension'      => Command\Extension::class,
		'package'        => Command\Package::class,
		'theme'          => Command\Theme::class,
		'product'        => Command\Product::class,
		'option'         => Command\Option::class,
		'attribute'      => Command\Attribute::class,
		'attribute-group' => Command\AttributeGroup::class,
		'filter'         => Command\Filter::class,
		'filter-group'   => Command\FilterGroup::class,
		'order'          => Command\Order::class,
		'customer'       => Command\Customer::class,
		'install'        => Command\Install::class
	];

	/**
	 * Options every command understands
	 */
	public const GLOBAL_OPTIONS = [
		'path'     => 'The shop folder (where index.php is). Default: the folder of this fc file.',
		'admin'    => 'The admin folder, if it was renamed and cannot be found.',
		'user'     => 'Run as this admin user (id, username or email). Default: the first user with full control.',
		'lang'     => 'Language of messages, the code of an installed language such as de-de. Default: en-gb.',
		'format'   => 'table, json, csv, yaml, ids or count. Default: table.',
		'fields'   => 'Columns to show, separated by commas.',
		'yes'      => 'Answer yes to every question.',
		'quiet'    => 'Only data and errors, no messages.',
		'no-color' => 'Plain text, no colours.',
		'debug'    => 'Show PHP warnings.'
	];

	public Output $output;

	public string $group = '';

	public string $command = '';

	/**
	 * @var string the folder the command was started from, for relative file names
	 */
	private string $cwd;

	/**
	 * @var array<string, mixed>
	 */
	private array $option = [];

	private ?Kernel $kernel = null;

	/**
	 * @param string $root the shop folder, with a slash at the end
	 */
	public function __construct(private string $root) {
		$this->cwd = (string)getcwd();
		$this->output = new Output();
	}

	/**
	 * Run the command line, return the exit code
	 *
	 * @param array<int, string> $argv
	 */
	public static function main(array $argv): int {
		array_shift($argv);

		[$args, $option] = self::parse($argv);

		if (isset($option['path']) && is_string($option['path'])) {
			$root = rtrim((string)realpath($option['path']), '/') . '/';

			if ($root === '/' || !is_file($root . 'index.php')) {
				fwrite(STDERR, 'Error: --path does not name an f-commerce folder.' . "\n");

				return 1;
			}
		} else {
			$root = dirname(__DIR__, 2) . '/';
		}

		$app = new self($root);

		return $app->run($args, $option);
	}

	/**
	 * Split the words into arguments and options. Options are --name=value or --name; -y and -q are short forms.
	 *
	 * @param array<int, string> $argv
	 *
	 * @return array{0: array<int, string>, 1: array<string, mixed>}
	 */
	public static function parse(array $argv): array {
		$args = [];
		$option = [];
		$only_args = false;

		foreach ($argv as $word) {
			if ($only_args) {
				$args[] = $word;
			} elseif ($word === '--') {
				$only_args = true;
			} elseif (str_starts_with($word, '--')) {
				$pair = explode('=', substr($word, 2), 2);

				$option[$pair[0]] = $pair[1] ?? true;
			} elseif ($word === '-y') {
				$option['yes'] = true;
			} elseif ($word === '-q') {
				$option['quiet'] = true;
			} elseif ($word === '-h') {
				$option['help'] = true;
			} else {
				$args[] = $word;
			}
		}

		return [$args, $option];
	}

	/**
	 * @param array<int, string>   $args
	 * @param array<string, mixed> $option
	 */
	public function run(array $args, array $option): int {
		$this->option = $option;

		$format = (string)($option['format'] ?? 'table');

		if (!in_array($format, ['table', 'json', 'csv', 'yaml', 'ids', 'count'], true)) {
			$format = 'table';
		}

		$this->output = new Output($format, !empty($option['quiet']), empty($option['no-color']) && stream_isatty(STDERR) && getenv('NO_COLOR') === false);

		try {
			if (!empty($option['version']) && !$args) {
				$this->output->line('f-commerce ' . Kernel::version($this->root));

				return 0;
			}

			if (!$args || $args[0] == 'help') {
				$this->help(array_slice($args, $args ? 1 : 0));

				return 0;
			}

			$group = array_shift($args);

			if (!isset(self::GROUPS[$group])) {
				throw new Error('"' . $group . '" is not a command. See: php fc help');
			}

			$class = self::GROUPS[$group];
			$info = $class::describe();

			// Commands of one word take every argument themselves
			if (!empty($info['single'])) {
				$command = 'run';
			} else {
				$command = (string)array_shift($args);
			}

			if (!empty($option['help']) || (!$command && empty($info['single']))) {
				$this->help([$group, $command]);

				return 0;
			}

			if (!isset($info['commands'][$command])) {
				throw new Error('"' . $group . ' ' . $command . '" is not a command. See: php fc help ' . $group);
			}

			$this->group = $group;
			$this->command = $command;

			$method = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $command))));

			$object = new $class($this, $args, $option);

			$result = $object->{$method}();

			return is_int($result) ? $result : 0;
		} catch (Error $e) {
			$this->output->error($e->getMessage());

			return 1;
		} catch (\Fcommerce\System\Library\Rest\Problem $e) {
			$message = $e->getMessage();

			foreach ($e->fields as $field => $text) {
				$message .= "\n  " . $field . ': ' . $text;
			}

			$this->output->error($message);

			return 1;
		} catch (\Throwable $e) {
			$this->output->error($e->getMessage() . (!empty($option['debug']) ? "\n" . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() : ''));

			return 1;
		}
	}

	/**
	 * The shop, started on first use
	 */
	public function kernel(): Kernel {
		if (!$this->kernel) {
			$this->kernel = Kernel::boot($this->root, $this->option);
		}

		return $this->kernel;
	}

	public function root(): string {
		return $this->root;
	}

	/**
	 * A file name from the command line, relative to the folder the command was started in
	 */
	public function path(string $path): string {
		if ($path === '' || $path[0] == '/' || preg_match('#^[A-Za-z]:[\\\\/]#', $path)) {
			return $path;
		}

		return rtrim($this->cwd, '/') . '/' . $path;
	}

	/**
	 * php fc help [group [command]]
	 *
	 * @param array<int, string> $args
	 */
	private function help(array $args): void {
		$out = $this->output;
		$group = $args[0] ?? '';
		$command = $args[1] ?? '';

		if ($group === '' || !isset(self::GROUPS[$group])) {
			if ($group !== '') {
				$out->error('"' . $group . '" is not a command.');
			}

			$out->line('f-commerce ' . Kernel::version($this->root) . ' command line');
			$out->line();
			$out->line('Usage: php fc <command> [<subcommand>] [arguments] [--options]');
			$out->line();
			$out->line('Commands:');

			foreach (self::GROUPS as $name => $class) {
				$out->line('  ' . str_pad($name, 16) . $class::describe()['summary']);
			}

			$out->line();
			$out->line('Options for every command:');

			foreach (self::GLOBAL_OPTIONS as $name => $text) {
				$out->line('  --' . str_pad($name, 14) . $text);
			}

			$out->line();
			$out->line('More: php fc help <command>, or the "Command line" page of the documentation.');

			return;
		}

		$class = self::GROUPS[$group];
		$info = $class::describe();

		if (!empty($info['single'])) {
			$command = 'run';
		}

		if ($command !== '' && isset($info['commands'][$command])) {
			[$summary, $usage, $options] = $info['commands'][$command] + [1 => '', 2 => []];

			$out->line($summary);
			$out->line();
			$out->line('Usage: php fc ' . $group . (empty($info['single']) ? ' ' . $command : '') . ($usage !== '' ? ' ' . $usage : ''));

			if ($options) {
				$out->line();
				$out->line('Options:');

				foreach ($options as $name => $text) {
					$out->line('  ' . str_pad($name, 22) . ' ' . $text);
				}
			}

			return;
		}

		$out->line($info['summary']);
		$out->line();
		$out->line('Usage: php fc ' . $group . ' <subcommand>');
		$out->line();
		$out->line('Subcommands:');

		foreach ($info['commands'] as $name => $detail) {
			$out->line('  ' . str_pad($name, 18) . $detail[0]);
		}

		$out->line();
		$out->line('More: php fc help ' . $group . ' <subcommand>');
	}
}
