<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Cadangan pengayaan DBpedia saat Fuseki tidak aktif: membaca langsung
 * semantic-data/links.ttl (owl:sameAs) dan semantic-data/dbpedia-all.ttl
 * (dbo:operator, dbo:thumbnail). Kedua berkas dihasilkan oleh skrip ekspor
 * proyek ini dengan format satu predikat per baris, sehingga cukup dibaca
 * per baris tanpa parser Turtle lengkap.
 */
class LocalDbpediaService
{
    private const DBR = 'http://dbpedia.org/resource/';

    /** @var array<string, array{dbpedia: string, operator: ?string, thumbnail: ?string}>|null */
    private ?array $index = null;

    public function __construct(private ?string $directory = null)
    {
        $this->directory ??= base_path('semantic-data');
    }

    /**
     * @return array{dbpedia: string, operator: ?string, thumbnail: ?string}|null
     */
    public function enrichment(string $airportId): ?array
    {
        return $this->index()[strtoupper(trim($airportId))] ?? null;
    }

    /**
     * @return array<string, array{dbpedia: string, operator: ?string, thumbnail: ?string}>
     */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $linksPath = $this->directory.'/links.ttl';
        $dbpediaPath = $this->directory.'/dbpedia-all.ttl';

        if (! is_file($linksPath) || ! is_file($dbpediaPath)) {
            return $this->index = [];
        }

        $cacheKey = 'dbpedia.local.'.md5($linksPath.filemtime($linksPath).$dbpediaPath.filemtime($dbpediaPath));

        return $this->index = Cache::rememberForever($cacheKey, fn (): array => $this->buildIndex($linksPath, $dbpediaPath));
    }

    /**
     * @return array<string, array{dbpedia: string, operator: ?string, thumbnail: ?string}>
     */
    private function buildIndex(string $linksPath, string $dbpediaPath): array
    {
        $resources = $this->parseDbpedia($dbpediaPath);
        $index = [];

        foreach (file($linksPath, FILE_IGNORE_NEW_LINES) as $line) {
            if (preg_match('/^af:(APT-\d+)\s+owl:sameAs\s+(\S+)\s*\.\s*$/', $line, $matches) !== 1) {
                continue;
            }

            $iri = $this->expand($matches[2]);
            $resource = $resources[$iri] ?? [];

            $index[$matches[1]] = [
                'dbpedia' => $iri,
                'operator' => $resource['operator'] ?? null,
                'thumbnail' => $resource['thumbnail'] ?? null,
            ];
        }

        return $index;
    }

    /**
     * @return array<string, array{operator?: string, thumbnail?: string}>
     */
    private function parseDbpedia(string $path): array
    {
        $resources = [];
        $subject = null;

        foreach (file($path, FILE_IGNORE_NEW_LINES) as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '@prefix')) {
                continue;
            }

            if ($subject === null && preg_match('/^(\S+)\s+(.*)$/', $line, $matches) === 1) {
                $subject = $this->expand($matches[1]);
                $line = $matches[2];
            }

            if ($subject !== null) {
                if (preg_match('/^dbo:thumbnail\s+<([^>]+)>/', $line, $matches) === 1) {
                    $resources[$subject]['thumbnail'] = preg_replace('#^http://#', 'https://', $matches[1]);
                } elseif (preg_match('/^dbo:operator\s+(<[^>]+>|[^\s,;]+)/', $line, $matches) === 1 && ! isset($resources[$subject]['operator'])) {
                    $resources[$subject]['operator'] = $this->resourceName($this->expand($matches[1]));
                }
            }

            if (str_ends_with($line, ' .') || $line === '.') {
                $subject = null;
            }
        }

        return $resources;
    }

    private function expand(string $term): string
    {
        if (str_starts_with($term, '<') && str_ends_with($term, '>')) {
            return substr($term, 1, -1);
        }

        return str_starts_with($term, 'dbr:') ? self::DBR.substr($term, 4) : $term;
    }

    private function resourceName(string $iri): string
    {
        return str_replace('_', ' ', urldecode(basename((string) parse_url($iri, PHP_URL_PATH))));
    }
}
