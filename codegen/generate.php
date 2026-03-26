<?php

/**
 * Code generator for Lolzteam API PHP client.
 *
 * Reads OpenAPI 3.x JSON schemas and generates typed PHP client classes
 * with methods for each endpoint.
 *
 * Usage:
 *   php codegen/generate.php
 *   php codegen/generate.php --forum-schema=path/to/forum.json --market-schema=path/to/market.json
 */

declare(strict_types=1);

$options = getopt('', ['forum-schema:', 'market-schema:', 'output-dir:']);

$forumSchema = $options['forum-schema'] ?? __DIR__ . '/schemas/forum.json';
$marketSchema = $options['market-schema'] ?? __DIR__ . '/schemas/market.json';
$outputDir = $options['output-dir'] ?? dirname(__DIR__) . '/src';

// ---------------------------------------------------------------------------
// Schema loader
// ---------------------------------------------------------------------------

function loadSchema(string $path): array
{
    if (!file_exists($path)) {
        fwrite(STDERR, "Schema not found: $path\n");
        exit(1);
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) {
        fwrite(STDERR, "Invalid JSON in: $path\n");
        exit(1);
    }
    return $data;
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

function operationIdToMethod(string $operationId): string
{
    return lcfirst($operationId);
}

function phpDocType(array $schema): string
{
    $type = $schema['type'] ?? 'string';
    return match ($type) {
        'integer' => 'int',
        'number' => 'float',
        'boolean' => 'bool',
        'array' => 'array',
        'object' => 'array',
        default => 'string',
    };
}

function phpParamType(array $schema): string
{
    $type = $schema['type'] ?? 'string';
    return match ($type) {
        'integer' => 'int',
        'number' => 'float|int',
        'boolean' => 'bool',
        'array' => 'array',
        'object' => 'array',
        default => 'string',
    };
}

function buildPathReplacer(string $path, array $pathParams): array
{
    $replacements = [];
    foreach ($pathParams as $p) {
        $name = $p['name'];
        $replacements['{' . $name . '}'] = '$' . camelCase($name);
    }
    return $replacements;
}

function camelCase(string $str): string
{
    $parts = preg_split('/[_\-]/', $str);
    $result = array_shift($parts);
    foreach ($parts as $part) {
        $result .= ucfirst($part);
    }
    return $result;
}

function indent(string $text, int $level = 1): string
{
    $prefix = str_repeat('    ', $level);
    $lines = explode("\n", $text);
    return implode("\n", array_map(fn($l) => $l === '' ? '' : $prefix . $l, $lines));
}

// ---------------------------------------------------------------------------
// Method generator
// ---------------------------------------------------------------------------

function generateMethod(string $httpMethod, string $path, array $operation): string
{
    $operationId = $operation['operationId'] ?? null;
    if (!$operationId) {
        return '';
    }

    $methodName = operationIdToMethod($operationId);
    $summary = $operation['summary'] ?? '';
    $params = $operation['parameters'] ?? [];

    // Separate path params and query/body params
    $pathParams = [];
    $queryParams = [];
    foreach ($params as $param) {
        if (($param['in'] ?? '') === 'path') {
            $pathParams[] = $param;
        } else {
            $queryParams[] = $param;
        }
    }

    // Build method signature
    $sigParts = [];
    $docParams = [];

    // Path params come first (required)
    foreach ($pathParams as $p) {
        $name = camelCase($p['name']);
        $type = phpParamType($p['schema'] ?? []);
        $sigParts[] = "$type \$$name";
        $docParams[] = " * @param $type \$$name " . ($p['description'] ?? $p['name']);
    }

    // Required query params
    foreach ($queryParams as $p) {
        if ($p['required'] ?? false) {
            $name = camelCase($p['name']);
            $type = phpParamType($p['schema'] ?? []);
            $sigParts[] = "$type \$$name";
            $docParams[] = " * @param $type \$$name " . ($p['description'] ?? $p['name']);
        }
    }

    // Optional query params
    foreach ($queryParams as $p) {
        if (!($p['required'] ?? false)) {
            $name = camelCase($p['name']);
            $type = phpParamType($p['schema'] ?? []);
            $sigParts[] = "$type|null \$$name = null";
            $docParams[] = " * @param $type|null \$$name " . ($p['description'] ?? $p['name']);
        }
    }

    $signature = implode(', ', $sigParts);

    // Build path expression
    $pathExpr = "'" . $path . "'";
    if (!empty($pathParams)) {
        $replacements = buildPathReplacer($path, $pathParams);
        $pathParts = [];
        $remaining = $path;
        foreach ($replacements as $placeholder => $var) {
            $remaining = str_replace($placeholder, "' . $var . '", $remaining);
        }
        $pathExpr = "'" . $remaining . "'";
        // Clean up empty string concatenations
        $pathExpr = str_replace(" . ''", '', $pathExpr);
        $pathExpr = str_replace("'' . ", '', $pathExpr);
    }

    // Build params array
    $paramLines = [];
    foreach ($queryParams as $p) {
        $originalName = $p['name'];
        $varName = camelCase($originalName);
        if ($p['required'] ?? false) {
            $paramLines[] = "    '$originalName' => \$$varName,";
        } else {
            $paramLines[] = "    '$originalName' => \$$varName,";
        }
    }

    $httpMethodUpper = strtoupper($httpMethod);

    // Build method body
    $body = '';
    if (!empty($queryParams)) {
        $body .= "\$params = array_filter([\n";
        $body .= implode("\n", $paramLines) . "\n";
        $body .= "], fn(\$v) => \$v !== null);\n\n";
        $body .= "return \$this->http->request('$httpMethodUpper', $pathExpr, \$params);";
    } else {
        $body .= "return \$this->http->request('$httpMethodUpper', $pathExpr);";
    }

    // Assemble
    $doc = "/**\n * $summary\n *\n";
    if (!empty($docParams)) {
        $doc .= implode("\n", $docParams) . "\n *\n";
    }
    $doc .= " * @return array<string, mixed>\n */";

    $method = "$doc\npublic function $methodName($signature): array\n{\n";
    $method .= indent($body) . "\n}";

    return $method;
}

// ---------------------------------------------------------------------------
// Class generator
// ---------------------------------------------------------------------------

function generateClientClass(
    string $namespace,
    string $className,
    string $defaultBaseUrl,
    array $schema,
): string {
    $methods = [];
    $paths = $schema['paths'] ?? [];

    foreach ($paths as $path => $pathItem) {
        foreach ($pathItem as $httpMethod => $operation) {
            if (!in_array($httpMethod, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                continue;
            }
            $method = generateMethod($httpMethod, $path, $operation);
            if ($method !== '') {
                $methods[] = $method;
            }
        }
    }

    $methodsCode = implode("\n\n", array_map(fn($m) => indent($m), $methods));

    return <<<PHP
<?php

/**
 * Auto-generated by codegen/generate.php — DO NOT EDIT MANUALLY.
 *
 * Regenerate with: composer generate
 */

declare(strict_types=1);

namespace $namespace;

use Lzteam\\Api\\Http\\HttpClient;

class $className
{
    public const BASE_URL = '$defaultBaseUrl';

    private HttpClient \$http;

    public function __construct(
        string \$token,
        ?string \$baseUrl = null,
        ?string \$proxy = null,
        int \$maxRetries = 5,
        float \$timeout = 300.0,
        array \$guzzleOptions = [],
    ) {
        \$this->http = new HttpClient(
            baseUrl: \$baseUrl ?? self::BASE_URL,
            token: \$token,
            proxy: \$proxy,
            maxRetries: \$maxRetries,
            timeout: \$timeout,
            guzzleOptions: \$guzzleOptions,
        );
    }

$methodsCode
}

PHP;
}

// ---------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------

echo "Loading forum schema: $forumSchema\n";
$forum = loadSchema($forumSchema);

echo "Loading market schema: $marketSchema\n";
$market = loadSchema($marketSchema);

$forumBaseUrl = $forum['servers'][0]['url'] ?? 'https://prod-api.lolz.live';
$marketBaseUrl = $market['servers'][0]['url'] ?? 'https://prod-api.lzt.market';

echo "Generating ForumClient...\n";
$forumCode = generateClientClass(
    'Lzteam\\Api\\Forum',
    'ForumClient',
    $forumBaseUrl,
    $forum,
);

echo "Generating MarketClient...\n";
$marketCode = generateClientClass(
    'Lzteam\\Api\\Market',
    'MarketClient',
    $marketBaseUrl,
    $market,
);

// Write files
$forumPath = $outputDir . '/Forum/ForumClient.php';
$marketPath = $outputDir . '/Market/MarketClient.php';

@mkdir(dirname($forumPath), 0755, true);
@mkdir(dirname($marketPath), 0755, true);

file_put_contents($forumPath, $forumCode);
echo "  -> $forumPath\n";

file_put_contents($marketPath, $marketCode);
echo "  -> $marketPath\n";

// Count methods
$forumMethods = substr_count($forumCode, 'public function ') - 1; // minus __construct
$marketMethods = substr_count($marketCode, 'public function ') - 1;

echo "\nDone! Generated $forumMethods forum methods and $marketMethods market methods.\n";
