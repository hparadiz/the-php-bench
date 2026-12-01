<?php

declare(strict_types=1);

namespace ThePHPBench\Bootgly;

use Bootgly\ADI\Databases\SQL;
use Bootgly\ADI\Databases\SQL\Builder\Auxiliaries\Operators;
use Bootgly\ADI\Databases\SQL\Builder\Identifier;

final class Tests extends \ThePHPBench\Test
	{
	private ?SQL $database = null;

	private string $deleteSql = '';

	/** @var list<string> */
	private array $insertColumns = [];

	private string $insertSql = '';

	private string $primaryKey = 'string_variable_id';

	private string $readSql = '';

	private string $table = 'string_variable';

	/** @var list<string> */
	private array $updateColumns = [];

	private string $updateSql = '';

	public function closeConnection() : void
		{
		$this->database = null;
		}

	public function delete(int $id) : bool
		{
		return 0 < $this->execute($this->deleteSql, [$id])->Result->affected;
		}

	public function init(\ThePHPBench\Configuration $config, array $lines, \ThePHPBench\BaseLine $runTimer) : static
		{
		$this->database = new SQL($this->databaseConfig($config));
		$this->table = $this->resolveScenario($config)->tableName;
		$this->primaryKey = $this->primaryKeyField();
		$this->loadSchema($lines, fn(string $sql) => $this->execute($sql), $runTimer);
		$this->compileStatements();

		return $this;
		}

	public function insert(int $id) : int
		{
		$payload = [$this->primaryKey => $id] + $this->payloadForRow($id);
		$parameters = [];

		foreach ($this->insertColumns as $column)
			{
			$parameters[] = $payload[$column];
			}

		$this->execute($this->insertSql, $parameters);

		return $id;
		}

	public function read(int $id) : ?object
		{
		$row = $this->execute($this->readSql, [$id])->Result->row;

		return [] === $row ? null : (object)$row;
		}

	public function update(int $id, int $to) : bool
		{
		$payload = $this->payloadForRow($to);
		$parameters = [];

		foreach ($this->updateColumns as $column)
			{
			$parameters[] = $payload[$column];
			}

		$parameters[] = $id;

		return 0 < $this->execute($this->updateSql, $parameters)->Result->affected;
		}

	/**
	 * Compile the four statement shapes once with the Query Builder, in the database's dialect.
	 * The hot path then only binds values: the builder is not rebuilt per operation.
	 */
	private function compileStatements() : void
		{
		$database = $this->requireDatabase();
		$table = new Identifier($this->table);
		$key = new Identifier($this->primaryKey);
		$columns = \array_keys([$this->primaryKey => 0] + $this->payloadForRow(1));

		$this->insertColumns = $columns;
		$this->updateColumns = \array_values(\array_filter($columns, fn(string $column) : bool => $column !== $this->primaryKey));

		$insert = $database->table($table)->insert();

		foreach ($this->insertColumns as $column)
			{
			$insert->set(new Identifier($column), null);
			}

		$update = $database->table($table)->update();

		foreach ($this->updateColumns as $column)
			{
			$update->set(new Identifier($column), null);
			}

		$update->filter($key, Operators::Equal, 0);

		$this->insertSql = $insert->compile()->SQL;
		$this->updateSql = $update->compile()->SQL;
		$this->readSql = $database->table($table)->filter($key, Operators::Equal, 0)->compile()->SQL;
		$this->deleteSql = $database->table($table)->delete()->filter($key, Operators::Equal, 0)->compile()->SQL;
		}

	/**
	 * @return array<string, mixed>
	 */
	private function databaseConfig(\ThePHPBench\Configuration $config) : array
		{
		$driver = $config->getDriver();

		return match ($driver) {
			'sqlite' => [
				'driver' => 'sqlite',
				'database' => $config->getDatabase(),
			],
			'mysql', 'pgsql' => [
				'driver' => $driver,
				'host' => $config->getHost(),
				'port' => $config->getPort(),
				'database' => $config->getDatabase(),
				'username' => $config->getUser(),
				'password' => $config->getPassword(),
				'pool' => ['min' => 1, 'max' => 1],
			],
			default => throw new \RuntimeException("Unsupported Bootgly driver: {$driver}"),
		};
		}

	/**
	 * @param list<mixed> $parameters
	 */
	private function execute(string $sql, array $parameters = []) : \Bootgly\ADI\Databases\SQL\Operation
		{
		$database = $this->requireDatabase();
		$operation = $database->await($database->query($sql, $parameters));

		if (null !== $operation->error)
			{
			throw new \RuntimeException("Bootgly SQL failed: {$operation->error} in {$sql}");
			}

		return $operation;
		}

	private function requireDatabase() : SQL
		{
		return $this->database ?? throw new \RuntimeException('Bootgly SQL not initialized');
		}
	}
