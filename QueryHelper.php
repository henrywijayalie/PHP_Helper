<?php

declare(strict_types=1);

/** Input-only parameter. The value must already have the specified PHP type. */
final readonly class DbParam
{
    public function __construct(public mixed $value, public int $type)
    {
    }
}

/** Developer-controlled SQL fragment for a projection, GROUP BY or HAVING operand. */
final readonly class DbRaw
{
    public function __construct(public string $sql)
    {
        if (trim($sql) === '') {
            throw new InvalidArgumentException('A trusted SQL expression must not be empty.');
        }
        if (preg_match('/\?|(?<!:):[A-Za-z_]|\$[0-9]/', $sql)) {
            throw new InvalidArgumentException('Use custom SQL for expressions with parameter-like tokens.');
        }
    }
}

/** An identifier used as a comparison value in a read condition. */
final readonly class DbColumn
{
    public function __construct(public string $name)
    {
    }
}

class DbQueryException extends RuntimeException
{
    public function __construct(
        public readonly string $stage,
        public readonly ?string $sqlState = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct('Database operation failed at ' . $stage . '.', 0, $previous);
    }
}

final class DbTransactionException extends DbQueryException
{
    public function __construct(
        Throwable $original,
        public readonly Throwable $cleanupError,
        public readonly string $outcome = 'rollbackUnknown',
    ) {
        parent::__construct('transaction cleanup', null, $original);
    }
}

final class DbCursorException extends DbQueryException
{
    public function __construct(Throwable $original, public readonly Throwable $cleanupError)
    {
        parent::__construct('cursor cleanup', null, $original);
    }
}

final class DbWarningException extends DbQueryException
{
    public function __construct(string $stage, public readonly int $warningCount)
    {
        parent::__construct($stage, '01000');
    }
}

final class DbBulkCopyException extends RuntimeException
{
    public function __construct(public readonly array $result, Throwable $previous)
    {
        parent::__construct('Bulk copy failed. Inspect the result counters.', 0, $previous);
    }
}

/** @internal */
final class DbhOptions
{
    public const COMMON = [
        'logger' => null,
        'slowMs' => 100.0,
        'tableWhitelist' => null,
        'columnWhitelist' => null,
        'maxParameters' => null,
    ];
    public const SELECT = [
        'columns' => ['*'],
        'distinct' => false,
        'joins' => [],
        'groupBy' => [],
        'having' => [],
        'orderBy' => [],
        'limit' => null,
        'offset' => null,
    ];
    public const BATCH = [
        'batchSize' => 500,
        'transactionMode' => 'ALL',
        'batchBytes' => 4194304,
        'warningPolicy' => null,
    ];
    public const MUTATION = ['warningPolicy' => null, 'atomicWarnings' => false];

    public static function read(array $options, array $defaults = []): array
    {
        $known = $defaults + self::COMMON;
        if ($options === []) {
            return $known;
        }
        if (array_diff_key($options, $known)) {
            throw new InvalidArgumentException('An unknown query option was supplied.');
        }
        return $options + $known;
    }

    public static function int(mixed $value, int $minimum, string $option, int $maximum = PHP_INT_MAX): int
    {
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            throw new InvalidArgumentException('Invalid integer for ' . $option . '.');
        }
        return $value;
    }

    public static function bool(mixed $value, string $option): bool
    {
        if (!is_bool($value)) {
            throw new InvalidArgumentException('Invalid boolean for ' . $option . '.');
        }
        return $value;
    }

    public static function list(mixed $value, string $option): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException('Expected a list for ' . $option . '.');
        }
        return $value;
    }
}

/** @internal */
final class DbhDialect
{
    public readonly string $driver;
    public readonly int $maxParameters;
    private readonly int $identifierLength;

    public function __construct(public readonly PDO $pdo, ?int $parameterLimit)
    {
        try {
            $this->driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $errorMode = $pdo->getAttribute(PDO::ATTR_ERRMODE);
        } catch (PDOException $error) {
            throw DbhExecution::error('driver detection', $pdo, $error);
        }
        if (!in_array($errorMode, [PDO::ERRMODE_EXCEPTION, PDO::ERRMODE_SILENT], true)) {
            throw new InvalidArgumentException('Use PDO ERRMODE_EXCEPTION or ERRMODE_SILENT.');
        }
        $limit = match ($this->driver) {
            'mysql', 'pgsql' => 65535,
            'sqlsrv' => 2100,
            'sqlite' => 999,
            default => throw new InvalidArgumentException('Unsupported PDO driver.'),
        };
        $this->maxParameters = $parameterLimit === null
            ? $limit
            : DbhOptions::int($parameterLimit, 1, 'maxParameters', $limit);
        $this->identifierLength = match ($this->driver) {
            'pgsql' => 63,
            'mysql' => 64,
            default => 128,
        };
    }

    public function identifier(mixed $name, int $parts = 1): string
    {
        if (!is_string($name) || strlen($name) > $parts * ($this->identifierLength + 1)) {
            throw new InvalidArgumentException('Invalid SQL identifier.');
        }
        if (!str_contains($name, '.')) {
            return $this->segment($name);
        }
        $segments = explode('.', $name);
        if (count($segments) > $parts) {
            throw new InvalidArgumentException('Too many SQL identifier segments.');
        }
        foreach ($segments as &$segment) {
            $segment = $this->segment($segment);
        }
        return implode('.', $segments);
    }

    private function segment(string $name): string
    {
        if (strlen($name) > $this->identifierLength || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $name)) {
            throw new InvalidArgumentException('Invalid SQL identifier segment.');
        }
        return match ($this->driver) {
            'mysql' => '`' . $name . '`',
            'sqlsrv', 'sqlite' => '[' . $name . ']',
            default => '"' . $name . '"',
        };
    }

    public function tableParts(): int
    {
        return $this->driver === 'sqlsrv' ? 3 : 2;
    }

    public function checkJoin(string $join): void
    {
        if ($join !== 'RIGHT' && $join !== 'FULL OUTER') {
            return;
        }
        if ($this->driver === 'mysql' && $join === 'FULL OUTER') {
            throw new InvalidArgumentException('FULL OUTER JOIN is unavailable for this dialect.');
        }
        if ($this->driver === 'sqlite') {
            try {
                $version = $this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            } catch (PDOException $error) {
                throw DbhExecution::error('server version', $this->pdo, $error);
            }
            if (!is_string($version) || version_compare($version, '3.39.0', '<')) {
                throw new InvalidArgumentException('RIGHT and FULL OUTER JOIN require SQLite 3.39 or newer.');
            }
        }
    }

    /** @return array{string,string} SELECT prefix and trailing pagination clause */
    public function pagination(?int $limit, ?int $offset, bool $ordered): array
    {
        if ($limit === null && $offset === null) {
            return ['', ''];
        }
        if ($this->driver === 'sqlsrv') {
            if ($offset === null) {
                return ['TOP (' . $limit . ') ', ''];
            }
            if (!$ordered) {
                throw new InvalidArgumentException('SQL Server OFFSET requires ORDER BY.');
            }
            $tail = ' OFFSET ' . $offset . ' ROWS';
            if ($limit !== null) {
                $tail .= ' FETCH NEXT ' . $limit . ' ROWS ONLY';
            }
            return ['', $tail];
        }
        $tail = $limit === null ? match ($this->driver) {
            'mysql' => ' LIMIT 18446744073709551615',
            'sqlite' => ' LIMIT -1',
            default => '',
        } : ' LIMIT ' . $limit;
        return ['', $tail . ($offset === null ? '' : ' OFFSET ' . $offset)];
    }
}

/** @internal */
final class DbhContext
{
    public readonly DbhDialect $dialect;
    public readonly bool $logging;
    private readonly ?array $tables;
    private readonly ?array $columns;

    public function __construct(public readonly PDO $pdo, public readonly array $options)
    {
        $maximum = $options['maxParameters'];
        if ($maximum !== null) {
            DbhOptions::int($maximum, 1, 'maxParameters');
        }
        if ($options['logger'] !== null && !is_callable($options['logger'])) {
            throw new InvalidArgumentException('logger must be callable.');
        }
        $this->logging = $options['logger'] !== null;
        $threshold = $options['slowMs'];
        if ((!is_int($threshold) && !is_float($threshold)) || !is_finite($threshold) || $threshold < 0) {
            throw new InvalidArgumentException('slowMs must be a finite nonnegative number.');
        }
        $this->dialect = new DbhDialect($pdo, $maximum);
        $this->tables = $this->whitelist($options['tableWhitelist'], $this->dialect->tableParts());
        $this->columns = $this->whitelist($options['columnWhitelist'], $this->dialect->tableParts() + 1);
    }

    private function whitelist(mixed $list, int $parts): ?array
    {
        if ($list === null) {
            return null;
        }
        $lookup = [];
        foreach (DbhOptions::list($list, 'identifier whitelist') as $name) {
            $this->dialect->identifier($name, $parts);
            $lookup[$name] = true;
        }
        return $lookup;
    }

    public function table(mixed $table): string
    {
        $sql = $this->dialect->identifier($table, $this->dialect->tableParts());
        if ($this->tables !== null && !isset($this->tables[$table])) {
            throw new InvalidArgumentException('Table is outside the identifier whitelist.');
        }
        return $sql;
    }

    public function column(mixed $column, bool $qualified = true, bool $wildcard = false): string
    {
        if ($wildcard && is_string($column) && ($column === '*' || str_ends_with($column, '.*'))) {
            if ($this->columns !== null) {
                throw new InvalidArgumentException('Wildcard projections are disabled by the column whitelist.');
            }
            return $column === '*'
                ? '*'
                : $this->dialect->identifier(substr($column, 0, -2), $this->dialect->tableParts()) . '.*';
        }
        $sql = $this->dialect->identifier($column, $qualified ? $this->dialect->tableParts() + 1 : 1);
        if ($this->columns !== null && !isset($this->columns[$column])) {
            throw new InvalidArgumentException('Column is outside the identifier whitelist.');
        }
        return $sql;
    }

    public function log(string $operation, string $stage, string $status, int|float $start, array $detail = []): void
    {
        if ($this->options['logger'] === null) {
            return;
        }
        $elapsed = (hrtime(true) - $start) / 1e6;
        try {
            ($this->options['logger'])([
                'operation' => $operation,
                'driver' => $this->dialect->driver,
                'stage' => $stage,
                'status' => $status,
                'elapsedMs' => $elapsed,
                'slow' => $elapsed >= $this->options['slowMs'],
            ] + $detail);
        } catch (Throwable) {
            // Observers must never alter the outcome of a database operation.
        }
    }

    public function warningPolicy(bool $onByDefault): string
    {
        $policy = $this->options['warningPolicy'] ?? match (true) {
            $onByDefault && $this->dialect->driver === 'mysql' => 'ERROR',
            default => 'IGNORE',
        };
        if (!in_array($policy, ['ERROR', 'LOG', 'IGNORE'], true)) {
            throw new InvalidArgumentException('warningPolicy must be ERROR, LOG or IGNORE.');
        }
        if ($policy !== 'IGNORE' && $this->dialect->driver !== 'mysql') {
            throw new InvalidArgumentException('Warning diagnostics are supported through pdo_mysql.');
        }
        if ($policy === 'LOG' && !$this->logging) {
            throw new InvalidArgumentException('warningPolicy LOG requires a logger.');
        }
        return $policy;
    }
}

/** @internal */
final class DbhParameters
{
    private array $values = [];

    public function __construct(private readonly int $maximum)
    {
    }

    public function add(mixed $value): string
    {
        $index = count($this->values);
        if ($index >= $this->maximum) {
            throw new InvalidArgumentException('Statement exceeds the allowed bind parameter count.');
        }
        $key = ':p' . $index;
        $this->values[$key] = self::value($value);
        return $key;
    }

    public function all(): array
    {
        return $this->values;
    }

    public static function isNull(mixed $value): bool
    {
        return $value === null || ($value instanceof DbParam && $value->type === PDO::PARAM_NULL
            && $value->value === null);
    }

    /** @return array{mixed,int} */
    public static function value(mixed $value): array
    {
        if (is_int($value)) {
            return [$value, PDO::PARAM_INT];
        }
        if (is_string($value)) {
            return [$value, PDO::PARAM_STR];
        }
        if ($value instanceof DbParam) {
            $type = $value->type;
            $value = $value->value;
            $valid = match ($type) {
                PDO::PARAM_NULL => $value === null,
                PDO::PARAM_INT => is_int($value),
                PDO::PARAM_BOOL => is_bool($value),
                PDO::PARAM_STR => is_string($value),
                PDO::PARAM_LOB => is_string($value) || self::stream($value),
                default => false,
            };
            if (!$valid) {
                throw new InvalidArgumentException('Explicit parameter type and value are incompatible.');
            }
            return [$value, $type];
        }
        return match (true) {
            $value === null => [null, PDO::PARAM_NULL],
            is_bool($value) => [$value, PDO::PARAM_BOOL],
            is_float($value) && is_finite($value) => [sprintf('%.17H', $value), PDO::PARAM_STR],
            $value instanceof DateTimeInterface => [$value->format('Y-m-d H:i:s.u'), PDO::PARAM_STR],
            self::stream($value) => [$value, PDO::PARAM_LOB],
            default => throw new InvalidArgumentException('Unsupported parameter value.'),
        };
    }

    private static function stream(mixed $value): bool
    {
        return is_resource($value) && get_resource_type($value) === 'stream';
    }

    public static function custom(array $parameters, int $maximum): array
    {
        if (count($parameters) > $maximum) {
            throw new InvalidArgumentException('Statement exceeds the allowed bind parameter count.');
        }
        $zeroBased = array_key_exists(0, $parameters);
        $mode = null;
        $result = [];
        foreach ($parameters as $key => $value) {
            $named = is_string($key);
            if ($mode !== null && $mode !== $named) {
                throw new InvalidArgumentException('Named and positional parameters cannot be mixed.');
            }
            $mode = $named;
            if ($named) {
                if (!preg_match('/\A:?[A-Za-z_][A-Za-z0-9_]*\z/', $key)) {
                    throw new InvalidArgumentException('Invalid named parameter.');
                }
                $key = ':' . ltrim($key, ':');
            } else {
                if ($key < 0 || $key > count($parameters) || ($zeroBased && $key === count($parameters))) {
                    throw new InvalidArgumentException('Positional parameters must use contiguous indexes.');
                }
                $key += (int) $zeroBased;
            }
            if (isset($result[$key])) {
                throw new InvalidArgumentException('Duplicate parameter name.');
            }
            $result[$key] = self::value($value);
        }
        return $result;
    }
}

/** @internal */
final class DbhExecution
{
    public static function error(string $stage, PDO|PDOStatement $handle, ?PDOException $cause = null): DbQueryException
    {
        $state = $cause?->errorInfo[0] ?? $cause?->getCode() ?? $handle->errorCode();
        $safe = is_string($state) && preg_match('/\A[A-Z0-9]{5}\z/', $state) && $state !== '00000';
        return new DbQueryException($stage, $safe ? $state : null, $cause);
    }

    public static function checked(string $stage, PDO|PDOStatement $handle, callable $action): mixed
    {
        try {
            $value = $action();
        } catch (PDOException $error) {
            throw self::error($stage, $handle, $error);
        }
        if ($value === false) {
            throw self::error($stage, $handle);
        }
        return $value;
    }

    public static function prepare(DbhContext $context, string $sql): PDOStatement
    {
        if (trim($sql) === '') {
            throw new InvalidArgumentException('SQL must not be empty.');
        }
        try {
            $stmt = $context->pdo->prepare($sql);
        } catch (PDOException $error) {
            throw self::error('prepare', $context->pdo, $error);
        }
        if ($stmt === false) {
            throw self::error('prepare', $context->pdo);
        }
        return $stmt;
    }

    public static function run(
        DbhContext $context,
        string $operation,
        string|PDOStatement $query,
        array $parameters,
        ?int $batchSize = null,
        ?PDOStatement $warningCheck = null,
        string $warningPolicy = 'ERROR',
        ?Closure $onExecuted = null,
    ): PDOStatement {
        $logging = $context->logging;
        $start = $logging ? hrtime(true) : 0;
        $detail = $logging && $batchSize !== null ? ['batchSize' => $batchSize] : [];
        try {
            $stmt = is_string($query) ? self::prepare($context, $query) : $query;
            try {
                $sqlServer = $context->dialect->driver === 'sqlsrv';
                foreach ($parameters as $key => [$value, $type]) {
                    if ($sqlServer && $type === PDO::PARAM_LOB) {
                        // PDO_SQLSRV exposes binary encoding as a bindParam driver option.
                        $binary[$key] = $value;
                        $bound = $stmt->bindParam($key, $binary[$key], PDO::PARAM_LOB, 0, PDO::SQLSRV_ENCODING_BINARY);
                    } else {
                        $bound = $stmt->bindValue($key, $value, $type);
                    }
                    if (!$bound) {
                        throw self::error('bind', $stmt);
                    }
                }
            } catch (PDOException $error) {
                throw self::error('bind', $stmt, $error);
            }
            try {
                if (!$stmt->execute()) {
                    throw self::error('execute', $stmt);
                }
            } catch (PDOException $error) {
                throw self::error('execute', $stmt, $error);
            }
            if ($onExecuted !== null) {
                try {
                    $onExecuted();
                } catch (Throwable $error) {
                    self::close($stmt, $error);
                    throw $error;
                }
            }
            if ($warningCheck !== null) {
                $warningStage = $operation === 'update' || $operation === 'execute'
                    ? 'mutation warning check' : 'insert warning check';
                try {
                    $count = self::mysqlWarnings($warningCheck, $warningStage);
                } catch (Throwable $error) {
                    self::close($stmt, $error);
                    throw $error;
                }
                if ($count > 0 && $warningPolicy === 'ERROR') {
                    $error = new DbWarningException($warningStage, $count);
                    self::close($stmt, $error);
                    throw $error;
                }
                if ($count > 0) {
                    $detail['warningCount'] = $count;
                }
            }
        } catch (DbQueryException $error) {
            if ($logging) {
                $detail['sqlState'] = $error->sqlState;
                if ($error instanceof DbWarningException) {
                    $detail['warningCount'] = $error->warningCount;
                }
                $context->log($operation, $error->stage, 'failed', $start, $detail);
            }
            throw $error;
        }
        if ($logging) {
            $context->log($operation, 'execute', 'ok', $start, $detail);
        }
        return $stmt;
    }

    private static function mysqlWarnings(PDOStatement $diagnostic, string $stage): int
    {
        // Run before any logger callback or ordinary SQL can replace the diagnostic area.
        $original = null;
        try {
            self::checked($stage, $diagnostic, $diagnostic->execute(...));
            $row = self::fetch($diagnostic, PDO::FETCH_NUM);
            if ($row === false || (!is_int($row[0]) && !(is_string($row[0]) && preg_match('/\A[0-9]+\z/', $row[0])))) {
                throw new DbQueryException($stage);
            }
            return (int) $row[0];
        } catch (Throwable $error) {
            $original = $error;
            throw $error;
        } finally {
            self::close($diagnostic, $original);
        }
    }

    public static function fetch(PDOStatement $stmt, int $mode = PDO::FETCH_ASSOC): array|false
    {
        try {
            $row = $stmt->fetch($mode);
        } catch (PDOException $error) {
            throw self::error('fetch', $stmt, $error);
        }
        self::checkFetchState($stmt);
        return $row;
    }

    private static function checkFetchState(PDOStatement $stmt): void
    {
        if (!in_array($stmt->errorCode(), [null, '00000', '02000'], true)) {
            throw self::error('fetch', $stmt);
        }
    }

    public static function consume(
        DbhContext $context,
        string $operation,
        PDOStatement $stmt,
        callable $consume,
    ): mixed {
        $logging = $context->logging;
        $start = $logging ? hrtime(true) : 0;
        $original = null;
        try {
            $result = $consume($stmt);
            self::checkFetchState($stmt);
        } catch (Throwable $error) {
            $original = $error instanceof PDOException ? self::error('fetch', $stmt, $error) : $error;
            if ($logging) {
                $context->log($operation, 'consume', 'failed', $start);
            }
            throw $original;
        } finally {
            self::close($stmt, $original);
        }
        if ($logging) {
            $mutating = in_array($operation, ['execute', 'insert', 'insertBatch', 'bulkCopy', 'update', 'delete'], true);
            $detail = $mutating && is_int($result) ? ['affectedRows' => $result] : [];
            $context->log($operation, 'consume', 'ok', $start, $detail);
        }
        return $result;
    }

    public static function close(PDOStatement $stmt, ?Throwable $original = null): void
    {
        try {
            try {
                if (!$stmt->closeCursor()) {
                    throw self::error('close cursor', $stmt);
                }
            } catch (PDOException $error) {
                throw self::error('close cursor', $stmt, $error);
            }
        } catch (Throwable $error) {
            if ($original === null) {
                throw $error;
            }
            throw new DbCursorException($original, $error);
        }
    }

    /**
     * PDOStatement does not expose its originating connection. Weak references
     * retain provenance only while a public db_query statement is alive.
     */
    public static function origin(PDOStatement|Generator $stmt, ?PDO $pdo = null): ?PDO
    {
        static $owners = null;
        $owners ??= new WeakMap();
        if ($pdo !== null) {
            $owners[$stmt] = WeakReference::create($pdo);
        }
        return ($owners[$stmt] ?? null)?->get();
    }
}

/** @internal */
final class DbhConditions
{
    private const COMPARISONS = ['=', '!=', '<>', '>', '<', '>=', '<=', 'LIKE', 'NOT LIKE'];
    private int $nodes = 0;

    public function __construct(
        private readonly DbhContext $context,
        private readonly DbhParameters $parameters,
        private readonly bool $read,
    ) {
    }

    /**
     * @return array{string,?bool} SQL and a proven constant truth value (if any).
     */
    public function compile(array $condition, int $depth = 0): array
    {
        if ($depth > 24 || ++$this->nodes > 4096 || count($condition) > 4096) {
            throw new InvalidArgumentException('Condition tree exceeds its depth or size limit.');
        }
        if ($condition === []) {
            if ($depth !== 0) {
                throw new InvalidArgumentException('Nested condition groups cannot be empty.');
            }
            return ['', true];
        }
        if (!array_is_list($condition)) {
            if ($this->nodes + count($condition) > 4096 || $depth === 24) {
                throw new InvalidArgumentException('Condition tree exceeds its depth or size limit.');
            }
            $this->nodes += count($condition);
            if (count($condition) === 1) {
                $column = array_key_first($condition);
                return $this->equality($column, $condition[$column]);
            }
            $items = [];
            foreach ($condition as $column => $value) {
                $items[] = $this->equality($column, $value);
            }
            return $this->combine('AND', $items);
        }

        $operator = is_string($condition[0]) ? strtoupper($condition[0]) : '';
        if (in_array($operator, ['AND', 'OR', 'NOT'], true) && is_array($condition[1] ?? null)) {
            if (count($condition) !== 2 || $condition[1] === []) {
                throw new InvalidArgumentException('Malformed condition group.');
            }
            if ($operator === 'NOT') {
                [$sql, $constant] = $this->compile($condition[1], $depth + 1);
                return ['NOT (' . $sql . ')', $constant === null ? null : !$constant];
            }
            $items = [];
            foreach (DbhOptions::list($condition[1], 'condition group') as $child) {
                if (!is_array($child)) {
                    throw new InvalidArgumentException('Each group member must be a condition.');
                }
                $items[] = $this->compile($child, $depth + 1);
            }
            return $this->combine($operator, $items);
        }
        return $this->comparison($condition);
    }

    private function equality(string|int $name, mixed $value): array
    {
        $column = $this->context->column($name);
        if (DbhParameters::isNull($value)) {
            return [$column . ' IS NULL', null];
        }
        $operand = $value instanceof DbColumn && $this->read
            ? $this->context->column($value->name)
            : $this->parameters->add($value);
        return [$column . ' = ' . $operand, null];
    }

    private function combine(string $operator, array $items): array
    {
        $sql = [];
        $decisive = $operator === 'OR';
        $hasDecisive = false;
        $hasUnknown = false;
        foreach ($items as [$fragment, $constant]) {
            $sql[] = $fragment;
            $hasDecisive = $hasDecisive || $constant === $decisive;
            $hasUnknown = $hasUnknown || $constant === null;
        }
        $constant = $hasDecisive ? $decisive : ($hasUnknown ? null : !$decisive);
        // Retain every compiled branch so any allocated placeholders are still used.
        return [count($sql) === 1 ? $sql[0] : '(' . implode(' ' . $operator . ' ', $sql) . ')', $constant];
    }

    private function comparison(array $condition): array
    {
        $operator = $condition[1] ?? null;
        if (!is_string($operator) || count($condition) > 3) {
            throw new InvalidArgumentException('Malformed comparison.');
        }
        $operator = strtoupper($operator);
        $left = $condition[0];
        $column = $left instanceof DbRaw && $this->read ? $left->sql : $this->context->column($left);

        if ($operator === 'IS NULL' || $operator === 'IS NOT NULL') {
            if (count($condition) !== 2) {
                throw new InvalidArgumentException('IS NULL and IS NOT NULL take no value.');
            }
            return [$column . ' ' . $operator, null];
        }
        if (count($condition) !== 3) {
            throw new InvalidArgumentException('Comparison requires exactly one value operand.');
        }
        $value = $condition[2];
        if (in_array($operator, ['IN', 'NOT IN', 'BETWEEN', 'NOT BETWEEN'], true)) {
            return $this->range($column, $operator, $value);
        }
        if (!in_array($operator, self::COMPARISONS, true)) {
            throw new InvalidArgumentException('Unsupported comparison operator.');
        }
        if (DbhParameters::isNull($value)) {
            return match ($operator) {
                '=' => [$column . ' IS NULL', null],
                '!=', '<>' => [$column . ' IS NOT NULL', null],
                default => throw new InvalidArgumentException('This comparison does not accept NULL.'),
            };
        }
        if ($value instanceof DbColumn && $this->read) {
            return [$column . ' ' . $operator . ' ' . $this->context->column($value->name), null];
        }
        return [$column . ' ' . $operator . ' ' . $this->parameters->add($value), null];
    }

    private function range(string $column, string $operator, mixed $value): array
    {
        $values = DbhOptions::list($value, 'comparison values');
        $between = $operator === 'BETWEEN' || $operator === 'NOT BETWEEN';
        if ($between && count($values) !== 2) {
            throw new InvalidArgumentException('BETWEEN requires exactly two values.');
        }
        if ($values === []) {
            return $operator === 'IN' ? ['1 = 0', false] : ['1 = 1', true];
        }
        $keys = [];
        foreach ($values as $item) {
            if (DbhParameters::isNull($item)) {
                throw new InvalidArgumentException(
                    'NULL is not allowed in a comparison list. Use an explicit NULL condition.',
                );
            }
            $keys[] = $this->parameters->add($item);
        }
        $operand = $between ? implode(' AND ', $keys) : '(' . implode(', ', $keys) . ')';
        return [$column . ' ' . $operator . ' ' . $operand, null];
    }
}

/** @internal */
final class DbhSelect
{
    private readonly DbhParameters $parameters;
    private readonly DbhConditions $conditions;

    public function __construct(private readonly DbhContext $context)
    {
        $this->parameters = new DbhParameters($context->dialect->maxParameters);
        $this->conditions = new DbhConditions($context, $this->parameters, true);
    }

    public function build(
        string|array $table,
        array $where,
        array $options,
        bool $count = false,
        bool $exists = false,
    ): array {
        $distinct = DbhOptions::bool($options['distinct'], 'distinct');
        $group = $options['groupBy'] === [] ? [] : DbhOptions::list($options['groupBy'], 'groupBy');
        $projections = DbhOptions::list($options['columns'], 'columns');
        $joins = $options['joins'] === [] ? [] : DbhOptions::list($options['joins'], 'joins');
        if (!is_array($options['having']) || $projections === []) {
            throw new InvalidArgumentException('SELECT needs a projection list and an array for HAVING.');
        }
        $plainWildcard = $projections === ['*'] && !$distinct && $group === [] && $options['having'] === [];
        if ($plainWildcard && ($exists || $count)) {
            $columns = $count ? '1 AS qh_one' : '1';
        } else {
            $columns = implode(', ', array_map($this->projection(...), $projections));
        }

        $from = ' FROM ' . $this->table($table);
        foreach ($joins as $join) {
            $from .= $this->join($join);
        }
        if ($where !== []) {
            [$filter] = $this->conditions->compile($where);
            $from .= ' WHERE ' . $filter;
        }
        if ($group !== []) {
            $from .= ' GROUP BY ' . implode(', ', array_map($this->expression(...), $group));
        }
        if ($options['having'] !== []) {
            [$having] = $this->conditions->compile($options['having']);
            $from .= ' HAVING ' . $having;
        }

        $prefix = 'SELECT ' . ($distinct ? 'DISTINCT ' : '');
        $select = $columns . $from;
        if ($count) {
            $function = $this->context->dialect->driver === 'sqlsrv' ? 'COUNT_BIG(*)' : 'COUNT(*)';
            $sql = 'SELECT ' . $function . ' FROM (' . $prefix . $select . ') AS qh_count';
            return [$sql, $this->parameters->all()];
        }
        $order = $options['orderBy'] === [] ? '' : $this->order($options['orderBy']);
        $limit = $options['limit'] === null ? null : DbhOptions::int($options['limit'], 1, 'limit');
        $offset = $options['offset'] === null ? null : DbhOptions::int($options['offset'], 0, 'offset');
        [$top, $tail] = $this->context->dialect->pagination($limit, $offset, $order !== '');
        return [$prefix . $top . $select . $order . $tail, $this->parameters->all()];
    }

    private function projection(mixed $column): string
    {
        if (is_array($column)) {
            [$expression, $alias] = $this->alias($column);
            return $this->expression($expression) . ' AS ' . $alias;
        }
        return $this->expression($column, true);
    }

    private function expression(mixed $expression, bool $wildcard = false): string
    {
        return $expression instanceof DbRaw ? $expression->sql : $this->context->column($expression, true, $wildcard);
    }

    private function alias(array $pair): array
    {
        if (!array_is_list($pair) || count($pair) !== 2) {
            throw new InvalidArgumentException('An aliased item must be [identifier or expression, alias].');
        }
        return [$pair[0], $this->context->dialect->identifier($pair[1])];
    }

    private function table(mixed $table): string
    {
        if (!is_array($table)) {
            return $this->context->table($table);
        }
        [$name, $alias] = $this->alias($table);
        return $this->context->table($name) . ' AS ' . $alias;
    }

    private function join(mixed $join): string
    {
        if (!is_array($join) || !array_is_list($join) || count($join) < 2 || !is_string($join[0])) {
            throw new InvalidArgumentException('A JOIN must specify its type and table.');
        }
        $type = strtoupper($join[0]);
        if (!in_array($type, ['INNER', 'LEFT', 'RIGHT', 'CROSS', 'FULL OUTER'], true)) {
            throw new InvalidArgumentException('Unsupported JOIN type.');
        }
        $this->context->dialect->checkJoin($type);
        $sql = ' ' . $type . ' JOIN ' . $this->table($join[1]);
        if ($type === 'CROSS' && count($join) === 2) {
            return $sql;
        }
        if ($type === 'CROSS' || count($join) !== 3 || !is_array($join[2]) || $join[2] === []) {
            throw new InvalidArgumentException('Non-CROSS JOIN needs an ON condition. CROSS JOIN accepts no ON.');
        }
        [$on] = $this->conditions->compile($join[2]);
        return $sql . ' ON ' . $on;
    }

    private function order(mixed $order): string
    {
        $columns = [];
        foreach (DbhOptions::list($order, 'orderBy') as $item) {
            if (is_string($item)) {
                $item = [$item, 'ASC'];
            }
            if (!is_array($item) || !array_is_list($item) || count($item) !== 2 || !is_string($item[1])) {
                throw new InvalidArgumentException('ORDER BY requires a column and optional ASC or DESC.');
            }
            $direction = strtoupper($item[1]);
            if ($direction !== 'ASC' && $direction !== 'DESC') {
                throw new InvalidArgumentException('Unsupported ORDER BY direction.');
            }
            $columns[] = $this->context->column($item[0]) . ' ' . $direction;
        }
        return $columns === [] ? '' : ' ORDER BY ' . implode(', ', $columns);
    }
}

/** @internal */
final class DbhTransaction
{
    private readonly bool $owned;
    private readonly string $savepoint;
    private readonly string $commitGuard;
    private readonly ?string $serverTransaction;
    public bool $rolledBack = false;

    public function __construct(private readonly DbhContext $context)
    {
        $pdo = $context->pdo;
        $this->owned = !self::active($pdo);
        $this->savepoint = 'qh_' . bin2hex(random_bytes(12));
        $this->commitGuard = $this->savepoint . '_c';
        if ($this->owned) {
            DbhExecution::checked('begin transaction', $pdo, $pdo->beginTransaction(...));
        }
        try {
            if ($context->dialect->driver === 'sqlsrv') {
                $this->serverTransaction = $this->sqlServerState()[0];
                if (!$this->owned) {
                    $this->command('savepoint', 'SAVE TRANSACTION ' . $this->savepoint);
                }
            } else {
                $this->serverTransaction = null;
                $this->command('savepoint', 'SAVEPOINT ' . $this->savepoint);
                if ($this->owned) {
                    $this->command('savepoint guard', 'SAVEPOINT ' . $this->commitGuard);
                }
            }
        } catch (Throwable $original) {
            // The callback has not received the connection yet.
            if ($this->owned) {
                try {
                    DbhExecution::checked('rollback', $pdo, $pdo->rollBack(...));
                } catch (Throwable $cleanup) {
                    throw new DbTransactionException($original, $cleanup);
                }
            }
            throw $original;
        }
    }

    public static function active(PDO $pdo): bool
    {
        try {
            return $pdo->inTransaction();
        } catch (PDOException $error) {
            throw DbhExecution::error('transaction state', $pdo, $error);
        }
    }

    private function command(string $stage, string $sql): void
    {
        DbhExecution::checked($stage, $this->context->pdo, fn () => $this->context->pdo->exec($sql));
    }

    private function complete(): void
    {
        $pdo = $this->context->pdo;
        if (!self::active($pdo)) {
            throw new DbQueryException('transaction ownership');
        }
        if ($this->serverTransaction !== null) {
            [$transaction, $state] = $this->sqlServerState();
            if ($transaction !== $this->serverTransaction) {
                throw new DbQueryException('transaction ownership');
            }
            if ($state !== 1) {
                throw new DbQueryException('uncommittable transaction');
            }
        } else {
            $guard = $this->owned ? $this->commitGuard : $this->savepoint;
            try {
                $this->command('release savepoint', 'RELEASE SAVEPOINT ' . $guard);
            } catch (DbQueryException $error) {
                throw new DbQueryException('transaction ownership', $error->sqlState, $error);
            }
        }
        if ($this->owned) {
            DbhExecution::checked('commit', $pdo, $pdo->commit(...));
        }
    }

    /** @return array{string,int} */
    private function sqlServerState(): array
    {
        $pdo = $this->context->pdo;
        $stmt = DbhExecution::checked(
            'transaction identity',
            $pdo,
            fn () => $pdo->query('SELECT CURRENT_TRANSACTION_ID(), XACT_STATE()'),
        );
        $original = null;
        try {
            $row = DbhExecution::fetch($stmt, PDO::FETCH_NUM);
        } catch (Throwable $error) {
            $original = $error;
            throw $error;
        } finally {
            DbhExecution::close($stmt, $original);
        }
        if ($row === false || !isset($row[0], $row[1]) || (int) $row[1] === 0) {
            throw new DbQueryException('transaction ownership');
        }
        return [(string) $row[0], (int) $row[1]];
    }

    private function rollback(): void
    {
        $pdo = $this->context->pdo;
        if (!self::active($pdo)) {
            // It may have been implicitly committed, aborted or disconnected.
            throw new DbQueryException('transaction state on rollback');
        }
        if ($this->serverTransaction !== null) {
            [$transaction, $state] = $this->sqlServerState();
            if ($transaction !== $this->serverTransaction) {
                throw new DbQueryException('transaction ownership');
            }
            if (!$this->owned) {
                if ($state !== 1) {
                    throw new DbQueryException('uncommittable transaction');
                }
                $this->command('rollback savepoint', 'ROLLBACK TRANSACTION ' . $this->savepoint);
            }
        } else {
            $this->command('rollback savepoint', 'ROLLBACK TO SAVEPOINT ' . $this->savepoint);
            if (!$this->owned) {
                $this->command('release savepoint', 'RELEASE SAVEPOINT ' . $this->savepoint);
            }
        }
        if ($this->owned) {
            DbhExecution::checked('rollback', $pdo, $pdo->rollBack(...));
        }
        $this->rolledBack = true;
    }

    public function run(callable $callback): mixed
    {
        $logging = $this->context->logging;
        $start = $logging ? hrtime(true) : 0;
        $returned = false;
        try {
            $result = $callback($this->context->pdo);
            $returned = true;
            $this->complete();
        } catch (Throwable $original) {
            try {
                $rejectedPgCommit = $this->owned && $this->context->dialect->driver === 'pgsql'
                    && $original instanceof DbQueryException && $original->stage === 'commit'
                    && str_starts_with($original->sqlState ?? '', '23') && !self::active($this->context->pdo);
                if ($rejectedPgCommit) {
                    // PostgreSQL has already rolled back a COMMIT rejected by a deferred constraint.
                    $this->rolledBack = true;
                } else {
                    $this->rollback();
                }
            } catch (Throwable $cleanup) {
                $outcome = $returned && $original instanceof DbQueryException && $original->stage === 'commit'
                    ? 'commitUnknown' : 'rollbackUnknown';
                if ($logging) {
                    $this->context->log('transaction', 'rollback', 'failed', $start, ['outcome' => $outcome]);
                }
                throw new DbTransactionException($original, $cleanup, $outcome);
            }
            if ($logging) {
                $this->context->log('transaction', 'rollback', 'ok', $start);
            }
            throw $original;
        }
        if ($logging) {
            $this->context->log('transaction', 'complete', 'ok', $start, ['savepoint' => !$this->owned]);
        }
        return $result;
    }
}

/** @internal */
final class DbhInsertWriter
{
    public readonly int $batchSize;
    public readonly int $batchBytes;
    private readonly string $table;
    private string $columns = '';
    private string $prefix = '';
    private ?PDOStatement $prepared = null;
    private ?PDOStatement $warningCheck = null;
    private int $preparedCount = 0;
    private int $rowLimit;
    private readonly string $warningPolicy;
    private string $tuple;

    public function __construct(
        private readonly DbhContext $context,
        string $table,
        private readonly string $strategy,
    ) {
        $this->table = $context->table($table);
        $this->batchSize = DbhOptions::int($context->options['batchSize'], 1, 'batchSize');
        $this->batchBytes = DbhOptions::int($context->options['batchBytes'], 1, 'batchBytes', 67108864);
        $this->warningPolicy = $context->warningPolicy(true);
    }

    public function configure(array $names): void
    {
        if ($names === []) {
            throw new InvalidArgumentException('INSERT needs at least one column.');
        }
        $columns = [];
        $seen = [];
        foreach ($names as $name) {
            $columns[] = $this->context->column($name, false);
            $key = strtolower($name);
            if (isset($seen[$key])) {
                throw new InvalidArgumentException('Duplicate destination column.');
            }
            $seen[$key] = true;
        }
        $this->columns = implode(', ', $columns);
        if ($this->strategy === 'NATIVE') {
            $this->rowLimit = min(10000, $this->batchSize);
            return;
        }
        $verb = $this->context->dialect->driver === 'sqlite' ? 'INSERT OR ABORT INTO ' : 'INSERT INTO ';
        $this->prefix = $verb . $this->table . ' (' . $this->columns . ') VALUES ';
        $this->tuple = '(' . implode(', ', array_fill(0, count($names), '?')) . ')';
        $sqlRows = intdiv(max(0, 262144 - strlen($this->prefix)), strlen($this->tuple) + 2);
        $bindRows = intdiv($this->context->dialect->maxParameters, count($names));
        $this->rowLimit = min(1000, $this->batchSize, $sqlRows, $bindRows);
        if ($this->rowLimit < 1) {
            throw new InvalidArgumentException('The column list exceeds the statement limits.');
        }
    }

    public function full(int $rows, int $bytes): bool
    {
        return $rows >= $this->rowLimit || $bytes >= $this->batchBytes;
    }

    public static function row(array $columns, array $source): array
    {
        $row = [];
        $bytes = 0;
        foreach ($columns as $key) {
            if (!array_key_exists($key, $source)) {
                throw new InvalidArgumentException('A required input column is missing.');
            }
            $parameter = DbhParameters::value($source[$key]);
            $row[] = $parameter;
            $bytes += is_string($parameter[0]) ? strlen($parameter[0]) + 16 : 16;
        }
        return [$row, $bytes];
    }

    public function write(array $rows, string $operation, ?DbhBulk $metrics = null): int
    {
        if ($this->strategy === 'NATIVE') {
            $lines = [];
            $serialize = $this->copyValue(...);
            foreach ($rows as $row) {
                $lines[] = implode("\t", array_map($serialize, $row));
            }
            $metrics?->attempt(count($rows));
            $this->copy($lines);
            // The PDO COPY API returns a boolean and exposes no server row count.
            return 0;
        }
        if ($this->strategy === 'PREPARED') {
            $executed = 0;
            foreach ($rows as $row) {
                $executed += $this->insert([$row], $operation, $metrics);
            }
            return $executed;
        }
        return $this->insert($rows, $operation, $metrics);
    }

    private function insert(array $rows, string $operation, ?DbhBulk $metrics): int
    {
        $size = count($rows);
        $bindings = [];
        $index = 0;
        foreach ($rows as $row) {
            foreach ($row as $parameter) {
                $bindings[++$index] = $parameter;
            }
        }
        $metrics?->attempt($size);
        $query = $this->prepared;
        if ($query === null || $size !== $this->preparedCount) {
            $this->prepared = null;
            $query = $this->prefix . implode(', ', array_fill(0, $size, $this->tuple));
        }
        try {
            if ($this->warningPolicy !== 'IGNORE') {
                // Preparing this diagnostic command after INSERT can replace its warning count.
                $this->warningCheck ??= DbhExecution::prepare($this->context, 'SHOW COUNT(*) WARNINGS');
            }
            $stmt = DbhExecution::run(
                $this->context,
                $operation,
                $query,
                $bindings,
                $size,
                $this->warningCheck,
                $this->warningPolicy,
            );
            $this->prepared = $stmt;
            $this->preparedCount = $size;
            $affected = DbhExecution::consume(
                $this->context,
                $operation,
                $stmt,
                static fn (PDOStatement $stmt) => $stmt->rowCount(),
            );
        } catch (Throwable $error) {
            // Some drivers leave a failed statement unusable even after transaction rollback.
            $this->prepared = null;
            throw $error;
        }
        $metrics?->executed($affected);
        if ($affected !== $size) {
            throw new DbQueryException('insert row count verification');
        }
        return $affected;
    }

    public static function nativeMethod(DbhContext $context): ?string
    {
        if ($context->dialect->driver !== 'pgsql') {
            return null;
        }
        $methods = PHP_VERSION_ID < 80500 ? ['copyFromArray', 'pgsqlCopyFromArray'] : ['copyFromArray'];
        foreach ($methods as $name) {
            if (is_callable([$context->pdo, $name])) {
                return $name;
            }
        }
        return null;
    }

    private function copy(array $lines): void
    {
        $pdo = $this->context->pdo;
        $method = self::nativeMethod($this->context);
        $logging = $this->context->logging;
        $start = $logging ? hrtime(true) : 0;
        $detail = $logging ? ['strategy' => 'NATIVE', 'batchSize' => count($lines)] : [];
        try {
            DbhExecution::checked(
                'native copy',
                $pdo,
                fn () => $pdo->$method($this->table, $lines, "\t", '~', $this->columns),
            );
        } catch (DbQueryException $error) {
            if ($logging) {
                $this->context->log(
                    'bulkCopy',
                    'native copy',
                    'failed',
                    $start,
                    $detail + ['sqlState' => $error->sqlState],
                );
            }
            throw $error;
        }
        if ($logging) {
            $this->context->log('bulkCopy', 'native copy', 'ok', $start, $detail);
        }
    }

    private function copyValue(array $parameter): string
    {
        [$value, $type] = $parameter;
        if ($value === null) {
            return '~';
        }
        if (is_resource($value)) {
            throw new InvalidArgumentException('Native COPY requires in-memory binary strings. Use BATCH for streams.');
        }
        if ($type === PDO::PARAM_LOB) {
            $value = '\\x' . bin2hex($value);
        } elseif (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        $value = (string) $value;
        if (str_contains($value, "\0")) {
            throw new InvalidArgumentException('PostgreSQL COPY text does not accept NUL in text fields.');
        }
        if ($value === '~') {
            return '\\176';
        }
        return strtr($value, [
            '\\' => '\\\\',
            "\t" => '\\t',
            "\n" => '\\n',
            "\r" => '\\r',
        ]);
    }
}

/** @internal */
final class DbhBulkCancellation extends RuntimeException
{
}

/** @internal */
final class DbhBulk
{
    public const OPTIONS = DbhOptions::BATCH + [
        'strategy' => 'AUTO',
        'columnMapping' => null,
        'autoMap' => true,
        'sourcePdo' => null,
        'continueOnError' => false,
        'maxErrors' => 10,
        'maxRecords' => null,
        'totalRows' => null,
        'progressEveryBatches' => 1,
        'onProgress' => null,
        'cancel' => null,
        'transform' => null,
    ];

    private readonly string $strategy;
    private readonly string $mode;
    private readonly bool $callerTransaction;
    private readonly DbhInsertWriter $writer;
    private readonly int|float $start;
    private ?array $mapping;
    private ?array $sourceFields = null;
    private int $rowsRead = 0;
    private int $rowsAttempted = 0;
    private ?int $rowsExecuted = 0;
    private ?int $rowsCommitted = 0;
    private int $batches = 0;
    private int $failedBatches = 0;
    private ?int $rowsFailed = 0;
    private ?int $rowsRolledBack = 0;
    private int $rowsSkipped = 0;
    private string $outcome = 'pending';
    private array $errors = [];

    public function __construct(
        private readonly DbhContext $context,
        string $table,
        private readonly iterable|PDOStatement $source,
    ) {
        $this->start = hrtime(true);
        $options = $context->options;
        if (!in_array($options['strategy'], ['AUTO', 'BATCH', 'PREPARED', 'NATIVE'], true)) {
            throw new InvalidArgumentException('Unsupported bulk copy strategy.');
        }
        $this->strategy = $options['strategy'] === 'AUTO' ? 'BATCH' : $options['strategy'];
        if ($this->strategy === 'NATIVE') {
            if (DbhInsertWriter::nativeMethod($context) === null) {
                throw new InvalidArgumentException('The destination PDO driver has no supported native COPY API.');
            }
            $this->rowsExecuted = null;
        }
        $this->mode = self::transactionMode($options['transactionMode']);
        $this->callerTransaction = DbhTransaction::active($context->pdo);
        if ($this->callerTransaction && $this->mode === 'BATCH') {
            throw new InvalidArgumentException('BATCH cannot independently commit a caller-owned transaction.');
        }
        if ($this->callerTransaction || $this->mode === 'NONE' || $this->strategy === 'NATIVE') {
            $this->rowsCommitted = null;
        }

        DbhOptions::bool($options['autoMap'], 'autoMap');
        DbhOptions::bool($options['continueOnError'], 'continueOnError');
        DbhOptions::int($options['maxErrors'], 1, 'maxErrors', 1000);
        DbhOptions::int($options['progressEveryBatches'], 1, 'progressEveryBatches');
        if ($options['maxRecords'] !== null) {
            DbhOptions::int($options['maxRecords'], 0, 'maxRecords');
        }
        if ($options['totalRows'] !== null) {
            DbhOptions::int($options['totalRows'], 0, 'totalRows');
        }
        foreach (['onProgress', 'cancel', 'transform'] as $name) {
            if ($options[$name] !== null && !is_callable($options[$name])) {
                throw new InvalidArgumentException($name . ' must be callable.');
            }
        }
        if ($options['continueOnError'] && ($this->mode !== 'BATCH' || $this->strategy === 'NATIVE')) {
            throw new InvalidArgumentException('continueOnError requires BATCH transactions and prepared INSERT.');
        }
        $this->validateSource($options['sourcePdo']);
        $this->writer = new DbhInsertWriter($context, $table, $this->strategy);
        if ($options['columnMapping'] !== null && !is_array($options['columnMapping'])) {
            throw new InvalidArgumentException('columnMapping must be an associative array.');
        }
        $this->mapping = $options['columnMapping'];
        if ($this->mapping !== null) {
            foreach ($this->mapping as $sourceName) {
                if (!is_string($sourceName) || $sourceName === '' || is_int(array_key_first([$sourceName => true]))) {
                    throw new InvalidArgumentException('Mappings require nonempty, non-positional source names.');
                }
            }
            $this->writer->configure(array_keys($this->mapping));
        } elseif (!$options['autoMap']) {
            throw new InvalidArgumentException('Provide columnMapping when autoMap is disabled.');
        }
    }

    public static function transactionMode(mixed $mode): string
    {
        if (!in_array($mode, ['ALL', 'BATCH', 'NONE'], true)) {
            throw new InvalidArgumentException('transactionMode must be ALL, BATCH or NONE.');
        }
        return $mode;
    }

    private function validateSource(mixed $declared): void
    {
        if ($declared !== null && !$declared instanceof PDO) {
            throw new InvalidArgumentException('sourcePdo must be a PDO connection.');
        }
        $known = $this->source instanceof PDOStatement || $this->source instanceof Generator
            ? DbhExecution::origin($this->source) : null;
        if ($known !== null && $declared !== null && $known !== $declared) {
            throw new InvalidArgumentException('sourcePdo does not match the source connection.');
        }
        $sourcePdo = $known ?? $declared;
        if ($sourcePdo === null && $this->source instanceof PDOStatement) {
            throw new InvalidArgumentException('Supply sourcePdo for a statement created outside db_query.');
        }
        if ($sourcePdo === $this->context->pdo) {
            throw new InvalidArgumentException('Use separate PDO connections for the active source and destination.');
        }
        if ($sourcePdo !== null) {
            $mode = DbhExecution::checked(
                'source error mode',
                $sourcePdo,
                fn () => $sourcePdo->getAttribute(PDO::ATTR_ERRMODE),
            );
            if (!in_array($mode, [PDO::ERRMODE_EXCEPTION, PDO::ERRMODE_SILENT], true)) {
                throw new InvalidArgumentException('Source PDO must use ERRMODE_EXCEPTION or ERRMODE_SILENT.');
            }
        }
    }

    private function rows(): iterable
    {
        if (!$this->source instanceof PDOStatement) {
            yield from $this->source;
            return;
        }
        while (($row = DbhExecution::fetch($this->source, PDO::FETCH_NAMED)) !== false) {
            foreach ($row as $value) {
                if (is_array($value)) {
                    throw new InvalidArgumentException('The source has duplicate column labels. Use unique aliases.');
                }
            }
            yield $row;
        }
    }

    private function map(mixed $record): array
    {
        $transform = $this->context->options['transform'];
        if ($transform !== null) {
            $record = $transform($record, $this->rowsRead);
        }
        if (!is_array($record) || $record === []) {
            throw new InvalidArgumentException('Each source record must be a nonempty associative array.');
        }
        if ($this->sourceFields === null) {
            foreach (array_keys($record) as $name) {
                if (!is_string($name) || $name === '') {
                    throw new InvalidArgumentException('Source records must have named columns.');
                }
            }
            $this->sourceFields = array_fill_keys(array_keys($record), true);
            if ($this->mapping === null) {
                $names = array_keys($record);
                $this->writer->configure($names);
                $this->mapping = array_combine($names, $names);
            }
        } elseif (count($record) !== count($this->sourceFields) || array_diff_key($this->sourceFields, $record)) {
            throw new InvalidArgumentException('Source records have inconsistent column sets.');
        }
        return DbhInsertWriter::row($this->mapping, $record);
    }

    public function attempt(int $rows): void
    {
        $this->rowsAttempted += $rows;
    }

    public function executed(int $rows): void
    {
        $this->rowsExecuted += $rows;
    }

    private function batch(array $rows): void
    {
        $transaction = null;
        ++$this->batches;
        $before = $this->rowsAttempted;
        $beforeExecuted = $this->rowsExecuted;
        try {
            $write = fn () => $this->writer->write($rows, 'bulkCopy', $this);
            if ($this->mode === 'BATCH') {
                if (DbhTransaction::active($this->context->pdo)) {
                    throw new DbQueryException('unexpected active transaction');
                }
                $transaction = new DbhTransaction($this->context);
                $executed = $transaction->run($write);
                if ($this->rowsCommitted !== null) {
                    $this->rowsCommitted += $executed;
                }
            } else {
                $write();
            }
        } catch (Throwable $error) {
            ++$this->failedBatches;
            if ($this->rowsAttempted !== $before) {
                $this->rowsFailed = null;
            }
            if ($error instanceof DbTransactionException) {
                $this->rowsCommitted = null;
                $this->rowsRolledBack = null;
            } elseif ($transaction?->rolledBack) {
                $this->rowsRolledBack = $beforeExecuted === null || $this->rowsRolledBack === null
                    ? null : $this->rowsRolledBack + $this->rowsExecuted - $beforeExecuted;
            }
            $state = $error instanceof DbQueryException ? $error->sqlState : null;
            if (count($this->errors) < $this->context->options['maxErrors']) {
                $this->errors[] = ['batch' => $this->batches, 'sqlState' => $state];
            }
            $canContinue = $this->context->options['continueOnError'] && ($transaction?->rolledBack ?? false)
                && $error instanceof DbQueryException && $error->stage === 'execute'
                && in_array(substr($state ?? '', 0, 2), ['22', '23'], true);
            if (!$canContinue || $this->failedBatches >= $this->context->options['maxErrors']) {
                throw $error;
            }
            $this->rowsSkipped += count($rows);
        }

        $progress = $this->context->options['onProgress'];
        if ($progress !== null && $this->batches % $this->context->options['progressEveryBatches'] === 0) {
            $progress($this->result('running'));
        }
        $this->checkCancellation();
    }

    private function checkCancellation(): void
    {
        $callback = $this->context->options['cancel'];
        if ($callback !== null && DbhOptions::bool($callback($this->result('running')), 'cancel callback result')) {
            throw new DbhBulkCancellation();
        }
    }

    private function transfer(): void
    {
        $original = null;
        try {
            $this->checkCancellation();
            $batch = [];
            $bytes = 0;
            foreach ($this->rows() as $record) {
                ++$this->rowsRead;
                $maxRecords = $this->context->options['maxRecords'];
                if ($maxRecords !== null && $this->rowsRead > $maxRecords) {
                    throw new InvalidArgumentException('Bulk copy exceeded maxRecords.');
                }
                [$row, $size] = $this->map($record);
                $batch[] = $row;
                $bytes += $size;
                if ($this->writer->full(count($batch), $bytes)) {
                    $this->batch($batch);
                    $batch = [];
                    $bytes = 0;
                }
            }
            if ($batch !== []) {
                $this->batch($batch);
            }
        } catch (Throwable $error) {
            $original = $error;
            throw $error;
        } finally {
            if ($this->source instanceof PDOStatement) {
                DbhExecution::close($this->source, $original);
            }
        }
    }

    public function run(): array
    {
        $transaction = null;
        $this->outcome = match (true) {
            $this->callerTransaction => 'pendingCallerCommit',
            $this->mode === 'NONE' => 'unmanaged',
            $this->mode === 'BATCH' => 'perBatch',
            default => 'pending',
        };
        try {
            if ($this->mode === 'ALL') {
                $transaction = new DbhTransaction($this->context);
                $transaction->run($this->transfer(...));
                if (!$this->callerTransaction) {
                    $this->outcome = 'committed';
                    $this->rowsCommitted = $this->rowsExecuted;
                }
            } else {
                $this->transfer();
            }
        } catch (Throwable $error) {
            if ($transaction?->rolledBack) {
                $this->outcome = $this->callerTransaction ? 'rolledBackToSavepoint' : 'rolledBack';
                $this->rowsCommitted = $this->callerTransaction ? null : 0;
                $this->rowsRolledBack = $this->rowsExecuted;
            } elseif ($error instanceof DbTransactionException) {
                $this->outcome = $error->outcome;
                $this->rowsCommitted = null;
                $this->rowsRolledBack = null;
            }
            if ($error instanceof DbhBulkCancellation) {
                return $this->finish('cancelled');
            }
            $partial = ($this->mode === 'BATCH' && $this->batches > $this->failedBatches)
                || ($this->mode === 'NONE' && ($this->batches > $this->failedBatches || $this->rowsExecuted > 0));
            throw new DbBulkCopyException($this->finish($partial ? 'partiallyCompleted' : 'failed'), $error);
        }
        if ($this->failedBatches > 0) {
            return $this->finish($this->batches > $this->failedBatches ? 'partiallyCompleted' : 'failed');
        }
        return $this->finish('completed');
    }

    private function finish(string $status): array
    {
        $result = $this->result($status);
        $this->context->log('bulkCopy', 'transfer', $status, $this->start, $result);
        return $result;
    }

    private function result(string $status): array
    {
        $elapsed = (hrtime(true) - $this->start) / 1e6;
        return [
            'status' => $status,
            'transactionOutcome' => $this->outcome,
            'rowsRead' => $this->rowsRead,
            'rowsAttempted' => $this->rowsAttempted,
            'rowsExecuted' => $this->rowsExecuted,
            'rowsCommitted' => $this->rowsCommitted,
            'rowsFailed' => $this->rowsFailed,
            'rowsRolledBack' => $this->rowsRolledBack,
            'rowsSkipped' => $this->rowsSkipped,
            'rowsWithUnknownOutcome' => match ($this->outcome) {
                'commitUnknown', 'rollbackUnknown', 'unmanaged' => null,
                default => $this->rowsExecuted === null && $this->rowsAttempted > 0
                    && $this->outcome !== 'rolledBack' && $this->outcome !== 'rolledBackToSavepoint'
                    ? $this->rowsAttempted : 0,
            },
            'batchesProcessed' => $this->batches,
            'failedBatches' => $this->failedBatches,
            'totalRows' => $this->context->options['totalRows'],
            'elapsedMs' => $elapsed,
            'rowsPerSecond' => $this->rowsExecuted === null || $elapsed <= 0
                ? null : $this->rowsExecuted * 1000 / $elapsed,
            'strategyUsed' => $this->strategy,
            'transactionMode' => $this->mode,
            'errors' => $this->errors,
        ];
    }
}

/** Execute trusted SQL. The caller owns the returned cursor. */
function db_query(PDO $pdo, string $sql, array $params = [], array $options = []): PDOStatement
{
    $context = new DbhContext($pdo, DbhOptions::read($options));
    $bindings = DbhParameters::custom($params, $context->dialect->maxParameters);
    $stmt = DbhExecution::run($context, 'query', $sql, $bindings);
    DbhExecution::origin($stmt, $pdo);
    return $stmt;
}

/** Execute trusted non-query SQL and return the driver's affected-row count. */
function db_execute(PDO $pdo, string $sql, array $params = [], array $options = []): int
{
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhOptions::MUTATION));
    $bindings = DbhParameters::custom($params, $context->dialect->maxParameters);
    return DbhCrud::mutate($context, 'execute', $sql, $bindings, false);
}

/** Fetch the first field of the first row. Use $found to distinguish SQL NULL from an empty result. */
function db_scalar(PDO $pdo, string $sql, array $params = [], ?bool &$found = null, array $options = []): mixed
{
    $found = false;
    $context = new DbhContext($pdo, DbhOptions::read($options));
    $bindings = DbhParameters::custom($params, $context->dialect->maxParameters);
    $stmt = DbhExecution::run($context, 'scalar', $sql, $bindings);
    $row = DbhExecution::consume(
        $context,
        'scalar',
        $stmt,
        static fn (PDOStatement $stmt) => DbhExecution::fetch($stmt, PDO::FETCH_NUM),
    );
    $found = $row !== false;
    return $found ? $row[0] : null;
}

/** Fetch associative rows using the SELECT builder. */
function db_select(PDO $pdo, string|array $table, array $where = [], array $options = []): array
{
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhOptions::SELECT));
    return DbhCrud::select($context, $table, $where, $context->options, 'select');
}

/** Fetch one associative row, or null when no row matches. */
function db_select_one(PDO $pdo, string|array $table, array $where = [], array $options = []): ?array
{
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhOptions::SELECT));
    return DbhCrud::select($context, $table, $where, $context->options, 'selectOne');
}

/** Test whether the SELECT builder produces any rows. */
function db_exists(PDO $pdo, string|array $table, array $where = [], array $options = []): bool
{
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhOptions::SELECT));
    return DbhCrud::select($context, $table, $where, $context->options, 'exists') !== null;
}

/** Count the rows of the SELECT before ORDER BY, LIMIT and OFFSET. */
function db_count(PDO $pdo, string|array $table, array $where = [], array $options = []): int
{
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhCrud::COUNT_OPTIONS));
    return DbhCrud::count($context, $table, $where, $context->options);
}

/** Paginate the SELECT. ORDER BY must end in a tie-breaker that makes the order unique. */
function db_paginate(
    PDO $pdo,
    string|array $table,
    array $where = [],
    int $page = 1,
    int $pageSize = 25,
    array $options = [],
): array {
    $defaults = DbhOptions::SELECT;
    unset($defaults['limit'], $defaults['offset']);
    $context = new DbhContext(
        $pdo,
        DbhOptions::read($options, $defaults + ['maxPageSize' => 100, 'withTotal' => true]),
    );
    $options = $context->options;
    $max = DbhOptions::int($options['maxPageSize'], 1, 'maxPageSize', 10000);
    DbhOptions::int($pageSize, 1, 'pageSize', $max);
    DbhOptions::int($page, 1, 'page', intdiv(PHP_INT_MAX, $pageSize));
    $withTotal = DbhOptions::bool($options['withTotal'], 'withTotal');
    if (DbhOptions::list($options['orderBy'], 'orderBy') === []) {
        throw new InvalidArgumentException('Pagination requires a deterministic ORDER BY.');
    }
    $options['limit'] = $withTotal ? $pageSize : $pageSize + 1;
    $options['offset'] = ($page - 1) * $pageSize;

    // Compile the page before issuing COUNT, so malformed order expressions fail early.
    [$sql, $params] = (new DbhSelect($context))->build($table, $where, $options);
    $total = $withTotal ? DbhCrud::count($context, $table, $where, $options) : null;
    $pages = $total === null ? null : intdiv($total, $pageSize) + (int) ($total % $pageSize !== 0);
    $data = [];
    if ($pages === null || $page <= $pages) {
        $stmt = DbhExecution::run($context, 'paginate', $sql, $params);
        $data = DbhExecution::consume(
            $context,
            'paginate',
            $stmt,
            static fn (PDOStatement $stmt) => $stmt->fetchAll(PDO::FETCH_ASSOC),
        );
    }
    $next = $pages === null ? count($data) > $pageSize : $page < $pages;
    if ($pages === null && $next) {
        array_pop($data);
    }
    return [
        'data' => $data,
        'page' => $page,
        'pageSize' => $pageSize,
        'totalRecords' => $total,
        'totalPages' => $pages,
        'hasNextPage' => $next,
        'hasPreviousPage' => $page > 1 && $pages !== 0,
    ];
}

/** Lazily execute SQL and yield associative rows. Release the generator to close the cursor early. */
function db_stream(PDO $pdo, string $sql, array $params = [], array $options = []): Generator
{
    $stream = (static function () use ($pdo, $sql, $params, $options): Generator {
        $context = new DbhContext($pdo, DbhOptions::read($options));
        $bindings = DbhParameters::custom($params, $context->dialect->maxParameters);
        $stmt = DbhExecution::run($context, 'stream', $sql, $bindings);
        $error = null;
        $activeMs = 0.0;
        $complete = false;
        $measure = $context->options['logger'] !== null;
        try {
            do {
                $start = $measure ? hrtime(true) : 0;
                $row = DbhExecution::fetch($stmt);
                if ($measure) {
                    $activeMs += (hrtime(true) - $start) / 1e6;
                }
                if ($row !== false) {
                    yield $row;
                }
            } while ($row !== false);
            $complete = true;
        } catch (Throwable $cause) {
            $error = $cause;
            throw $cause;
        } finally {
            $start = hrtime(true);
            DbhExecution::close($stmt, $error);
            $status = $error !== null ? 'failed' : ($complete ? 'ok' : 'closed');
            $context->log('stream', 'close cursor', $status, $start, ['fetchMs' => $activeMs]);
        }
    })();
    DbhExecution::origin($stream, $pdo);
    return $stream;
}

/** Insert one record. Missing columns use database defaults and explicit nulls bind as NULL. */
function db_insert(
    PDO $pdo,
    string $table,
    array $data,
    array $options = [],
    ?string &$generatedId = null,
): int {
    $captureId = func_num_args() >= 5;
    if ($captureId) {
        $generatedId = null;
    }
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhOptions::MUTATION));
    if ($captureId && $context->dialect->driver !== 'mysql') {
        throw new InvalidArgumentException('The generatedId output is supported through pdo_mysql.');
    }
    if ($data === []) {
        throw new InvalidArgumentException('INSERT data must not be empty.');
    }
    $parameters = new DbhParameters($context->dialect->maxParameters);
    $columns = [];
    $keys = [];
    $seen = [];
    foreach ($data as $column => $value) {
        $columns[] = $context->column($column, false);
        $key = strtolower($column);
        if (isset($seen[$key])) {
            throw new InvalidArgumentException('Duplicate destination column.');
        }
        $seen[$key] = true;
        $keys[] = $parameters->add($value);
    }
    $verb = $context->dialect->driver === 'sqlite' ? 'INSERT OR ABORT INTO ' : 'INSERT INTO ';
    $sql = $verb . $context->table($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $keys) . ')';
    $id = null;
    $capture = $captureId ? static function () use ($pdo, &$id): void {
        $id = DbhExecution::checked('last insert ID', $pdo, $pdo->lastInsertId(...));
    } : null;
    $affected = DbhCrud::mutate($context, 'insert', $sql, $parameters->all(), true, $capture);
    if ($captureId) {
        $generatedId = $id;
    }
    return $affected;
}

/** Insert a single-pass iterable of records with matching sets of named columns. */
function db_insert_batch(PDO $pdo, string $table, iterable $records, array $options = []): int
{
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhOptions::BATCH));
    $mode = DbhBulk::transactionMode($context->options['transactionMode']);
    $sameStream = $records instanceof Generator && DbhExecution::origin($records) === $pdo;
    if ($records instanceof PDOStatement || $sameStream) {
        throw new InvalidArgumentException('Use bulk copy with a separate connection for a database cursor source.');
    }
    if ($mode === 'BATCH' && DbhTransaction::active($pdo)) {
        throw new InvalidArgumentException('BATCH cannot independently commit a caller-owned transaction.');
    }
    if ($records === []) {
        // Validate destination and batch options consistently even for an empty iterable.
        new DbhInsertWriter($context, $table, 'BATCH');
        return 0;
    }
    $writer = new DbhInsertWriter($context, $table, 'BATCH');
    $write = static function (array $rows) use ($writer, $context, $mode): int {
        $insert = static fn () => $writer->write($rows, 'insertBatch');
        if ($mode !== 'BATCH') {
            return $insert();
        }
        if (DbhTransaction::active($context->pdo)) {
            throw new DbQueryException('unexpected active transaction');
        }
        return (new DbhTransaction($context))->run($insert);
    };
    $iterate = static function () use ($records, $writer, $write): int {
        $columns = null;
        $batch = [];
        $bytes = 0;
        $inserted = 0;
        foreach ($records as $record) {
            if (!is_array($record) || $record === []) {
                throw new InvalidArgumentException('Each INSERT record must be a nonempty associative array.');
            }
            if ($columns === null) {
                $columns = array_keys($record);
                $writer->configure($columns);
            }
            if (count($record) !== count($columns)) {
                throw new InvalidArgumentException('INSERT records must have matching column sets.');
            }
            [$row, $size] = DbhInsertWriter::row($columns, $record);
            $batch[] = $row;
            $bytes += $size;
            if ($writer->full(count($batch), $bytes)) {
                $inserted += $write($batch);
                $batch = [];
                $bytes = 0;
            }
        }
        return $batch === [] ? $inserted : $inserted + $write($batch);
    };
    return $mode === 'ALL' ? (new DbhTransaction($context))->run($iterate) : $iterate();
}

/** Stream and map a source into a destination table with explicit transaction and error semantics. */
function db_bulkCopy(PDO $pdo, string $table, iterable|PDOStatement $source, array $options = []): array
{
    if (($options['strategy'] ?? null) === 'NATIVE') {
        $options += ['batchSize' => 5000];
    }
    $context = new DbhContext($pdo, DbhOptions::read($options, DbhBulk::OPTIONS));
    return (new DbhBulk($context, $table, $source))->run();
}

/** Update rows. An empty or provably unconditional predicate needs allowMass. */
function db_update(PDO $pdo, string $table, array $data, array $where = [], array $options = []): int
{
    if ($data === []) {
        throw new InvalidArgumentException('UPDATE data must not be empty.');
    }
    $context = new DbhContext($pdo, DbhOptions::read($options, ['allowMass' => false] + DbhOptions::MUTATION));
    $parameters = new DbhParameters($context->dialect->maxParameters);
    $sets = [];
    $seen = [];
    foreach ($data as $column => $value) {
        $name = $context->column($column, false);
        $key = strtolower($column);
        if (isset($seen[$key])) {
            throw new InvalidArgumentException('Duplicate destination column.');
        }
        $seen[$key] = true;
        $sets[] = $name . ' = ' . $parameters->add($value);
    }
    $verb = $context->dialect->driver === 'sqlite' ? 'UPDATE OR ABORT ' : 'UPDATE ';
    $sql = $verb . $context->table($table) . ' SET ' . implode(', ', $sets);
    $sql .= DbhCrud::mutationFilter($context, $parameters, $where);
    return DbhCrud::mutate($context, 'update', $sql, $parameters->all(), true);
}

/** Delete rows. An empty or provably unconditional predicate needs allowMass. */
function db_delete(PDO $pdo, string $table, array $where = [], array $options = []): int
{
    $context = new DbhContext($pdo, DbhOptions::read($options, ['allowMass' => false]));
    $parameters = new DbhParameters($context->dialect->maxParameters);
    $sql = 'DELETE FROM ' . $context->table($table) . DbhCrud::mutationFilter($context, $parameters, $where);
    return DbhCrud::affected($context, 'delete', $sql, $parameters->all());
}

/** Run a callback in an owned transaction or a savepoint, and return the callback result. */
function db_transaction(PDO $pdo, callable $callback, array $options = []): mixed
{
    $context = new DbhContext($pdo, DbhOptions::read($options));
    return (new DbhTransaction($context))->run($callback);
}

/** Return the driver-native ID as a string. Retrieve it on the same connection immediately after INSERT. */
function db_last_insert_id(PDO $pdo, ?string $sequence = null, array $options = []): string
{
    $context = new DbhContext($pdo, DbhOptions::read($options));
    if ($sequence !== null) {
        if (!in_array($context->dialect->driver, ['pgsql', 'sqlsrv'], true)) {
            throw new InvalidArgumentException('This PDO driver does not support a named sequence.');
        }
        $name = $context->dialect->identifier($sequence, $context->dialect->tableParts());
        if ($context->dialect->driver === 'pgsql') {
            $sequence = $name;
        }
    }
    $id = DbhExecution::checked('last insert ID', $pdo, static fn () => $pdo->lastInsertId($sequence));
    if ($context->dialect->driver !== 'mysql' || $id !== '0') {
        return $id;
    }
    // MySQL's diagnostic statement can reset PDO's cached ID without changing the session ID.
    $stmt = DbhExecution::run($context, 'lastInsertId', 'SELECT LAST_INSERT_ID()', []);
    $row = DbhExecution::consume(
        $context,
        'lastInsertId',
        $stmt,
        static fn (PDOStatement $stmt) => DbhExecution::fetch($stmt, PDO::FETCH_NUM),
    );
    if ($row === false || !isset($row[0])) {
        throw new DbQueryException('last insert ID');
    }
    return (string) $row[0];
}

/** @internal */
final class DbhCrud
{
    public const COUNT_OPTIONS = [
        'columns' => ['*'],
        'distinct' => false,
        'joins' => [],
        'groupBy' => [],
        'having' => [],
    ];

    public static function affected(
        DbhContext $context,
        string $operation,
        string $sql,
        array $bindings,
        ?Closure $onExecuted = null,
    ): int {
        $stmt = DbhExecution::run($context, $operation, $sql, $bindings, onExecuted: $onExecuted);
        return DbhExecution::consume($context, $operation, $stmt, static fn ($stmt) => $stmt->rowCount());
    }

    public static function mutate(
        DbhContext $context,
        string $operation,
        string $sql,
        array $bindings,
        bool $warnByDefault,
        ?Closure $onExecuted = null,
    ): int {
        $atomic = DbhOptions::bool($context->options['atomicWarnings'], 'atomicWarnings');
        $policy = $context->warningPolicy($warnByDefault);
        if ($atomic && $policy !== 'ERROR') {
            throw new InvalidArgumentException('atomicWarnings requires warningPolicy ERROR.');
        }
        if ($policy === 'IGNORE') {
            return self::affected($context, $operation, $sql, $bindings, $onExecuted);
        }
        $run = static function () use ($context, $operation, $sql, $bindings, $policy, $onExecuted): int {
            $diagnostic = DbhExecution::prepare($context, 'SHOW COUNT(*) WARNINGS');
            $stmt = DbhExecution::run($context, $operation, $sql, $bindings, null, $diagnostic, $policy, $onExecuted);
            return DbhExecution::consume($context, $operation, $stmt, static fn (PDOStatement $stmt) => $stmt->rowCount());
        };
        return $policy === 'ERROR' && ($atomic || DbhTransaction::active($context->pdo))
            ? (new DbhTransaction($context))->run($run) : $run();
    }

    public static function select(
        DbhContext $context,
        string|array $table,
        array $where,
        array $options,
        string $operation,
    ): ?array {
        if ($operation !== 'select') {
            if ($options['limit'] !== null) {
                throw new InvalidArgumentException('This operation already limits the SELECT to one row.');
            }
            $options['limit'] = 1;
        }
        [$sql, $bindings] = (new DbhSelect($context))->build($table, $where, $options, false, $operation === 'exists');
        $stmt = DbhExecution::run($context, $operation, $sql, $bindings);
        if ($operation === 'select') {
            return DbhExecution::consume(
                $context,
                $operation,
                $stmt,
                static fn (PDOStatement $stmt) => $stmt->fetchAll(PDO::FETCH_ASSOC),
            );
        }
        $row = DbhExecution::consume(
            $context,
            $operation,
            $stmt,
            static fn (PDOStatement $stmt) => $stmt->fetch(PDO::FETCH_ASSOC),
        );
        return $row === false ? null : $row;
    }

    public static function count(DbhContext $context, string|array $table, array $where, array $options): int
    {
        [$sql, $bindings] = (new DbhSelect($context))->build($table, $where, $options, true);
        $stmt = DbhExecution::run($context, 'count', $sql, $bindings);
        $row = DbhExecution::consume(
            $context,
            'count',
            $stmt,
            static fn (PDOStatement $stmt) => DbhExecution::fetch($stmt, PDO::FETCH_NUM),
        );
        $value = $row[0] ?? null;
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        $maximum = (string) PHP_INT_MAX;
        if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) || strlen($value) > strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) > 0)
        ) {
            throw new OverflowException('COUNT result is not a representable nonnegative PHP integer.');
        }
        return (int) $value;
    }

    public static function mutationFilter(DbhContext $context, DbhParameters $parameters, array $where): string
    {
        [$filter, $constant] = (new DbhConditions($context, $parameters, false))->compile($where);
        if (!DbhOptions::bool($context->options['allowMass'], 'allowMass') && $constant === true) {
            throw new InvalidArgumentException('Unconditional mutation requires allowMass=true.');
        }
        return $filter === '' ? '' : ' WHERE ' . $filter;
    }
}
