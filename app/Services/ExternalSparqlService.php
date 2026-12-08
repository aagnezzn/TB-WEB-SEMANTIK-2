<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien SPARQL untuk endpoint eksternal (DBpedia) yang dipakai
 * untuk memperkaya data bandara dari dataset AeroFind sendiri.
 */
class ExternalSparqlService
{
    public const DBPEDIA_ENDPOINT = 'https://dbpedia.org/sparql';

    /**
     * Membangun pola graf DBpedia. Variabel ?wikiIri harus sudah terikat sebelum pola
     * dievaluasi. Bila kode ICAO diberikan, resource juga dicocokkan lewat
     * dbo:icaoLocationIdentifier untuk judul Wikipedia yang tidak cocok.
     */
    public static function enrichmentPattern(?string $icaoCode = null): string
    {
        $match = '{ ?dbpedia foaf:isPrimaryTopicOf ?wikiIri }';

        if ($icaoCode !== null && preg_match('/^[A-Za-z0-9]{3,8}$/', $icaoCode)) {
            $icao = strtoupper($icaoCode);
            $match .= " UNION { VALUES ?icaoLiteral { \"{$icao}\" \"{$icao}\"@en } ?dbpedia dbo:icaoLocationIdentifier ?icaoLiteral }";
        }

        return $match.'
OPTIONAL { ?dbpedia dbo:abstract ?abstract . FILTER(lang(?abstract) = "en") }
OPTIONAL { ?dbpedia dbo:operator ?operatorIri . ?operatorIri rdfs:label ?operator . FILTER(lang(?operator) = "en") }
OPTIONAL { ?dbpedia dbo:openingDate ?opened }
OPTIONAL { ?dbpedia dbo:thumbnail ?thumbnail }';
    }

    public const PREFIXES = <<<'SPARQL'
PREFIX foaf: <http://xmlns.com/foaf/0.1/>
PREFIX dbo: <http://dbpedia.org/ontology/>
PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#>
SPARQL;

    /**
     * Menjalankan kueri SELECT ke endpoint SPARQL eksternal.
     *
     * @return array<string, mixed>
     */
    public function select(string $query, string $endpoint = self::DBPEDIA_ENDPOINT): array
    {
        $response = Http::timeout(10)
            ->connectTimeout(4)
            ->accept('application/sparql-results+json')
            ->asForm()
            ->post($endpoint, ['query' => $query]);

        $response->throw();

        return $response->json() ?? [];
    }

    /**
     * Mengambil data tambahan bandara dari DBpedia berdasarkan tautan Wikipedia.
     * Judul artikel langsung dipetakan ke resource DBpedia lalu mengikuti
     * dbo:wikiPageRedirects, sehingga judul lama/beda ejaan (mis. "Soekarno-Hatta"
     * vs "Soekarno–Hatta") tetap ketemu tanpa pencocokan ICAO yang lambat.
     * Kegagalan juga di-cache sebentar supaya halaman tidak menunggu timeout berulang.
     *
     * @return array{dbpedia: ?string, abstract: ?string, operator: ?string, opened: ?string, thumbnail: ?string}|null
     */
    public function enrichmentForWikipediaLink(?string $wikipediaLink): ?array
    {
        $resourceIri = self::resourceIriFromWikipediaLink($wikipediaLink);

        if ($resourceIri === null) {
            return null;
        }

        $cacheKey = 'dbpedia.enrichment.v2.'.md5($resourceIri);
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached['result'];
        }

        try {
            $query = self::PREFIXES."\nSELECT ?dbpedia ?abstract ?operator ?opened ?thumbnail WHERE {\n"
                ."VALUES ?page { <{$resourceIri}> }\n"
                ."OPTIONAL { ?page dbo:wikiPageRedirects ?target }\n"
                ."BIND(COALESCE(?target, ?page) AS ?dbpedia)\n"
                .'OPTIONAL { ?dbpedia dbo:abstract ?abstract . FILTER(lang(?abstract) = "en") }
OPTIONAL { ?dbpedia dbo:operator ?operatorIri . ?operatorIri rdfs:label ?operator . FILTER(lang(?operator) = "en") }
OPTIONAL { ?dbpedia dbo:openingDate ?opened }
OPTIONAL { ?dbpedia dbo:thumbnail ?thumbnail }'
                ."\n} LIMIT 1";

            $result = self::normalizeBinding($this->select($query)['results']['bindings'][0] ?? null);

            // Resource tanpa data apa pun (tidak ada di DBpedia) dianggap kosong.
            if ($result !== null && $result['abstract'] === null && $result['operator'] === null && $result['opened'] === null && $result['thumbnail'] === null) {
                $result = null;
            }

            Cache::put($cacheKey, ['result' => $result], now()->addDay());

            return $result;
        } catch (Throwable $e) {
            report($e);
            Cache::put($cacheKey, ['result' => null], now()->addMinutes(15));

            return null;
        }
    }

    /**
     * "https://en.wikipedia.org/wiki/Judul" menjadi "http://dbpedia.org/resource/Judul".
     */
    public static function resourceIriFromWikipediaLink(?string $wikipediaLink): ?string
    {
        $path = (string) parse_url(trim((string) $wikipediaLink), PHP_URL_PATH);

        if (! str_starts_with($path, '/wiki/')) {
            return null;
        }

        $title = str_replace(' ', '_', rawurldecode(substr($path, 6)));

        if ($title === '' || preg_match('/[<>"{}|\\\\^`\s]/u', $title) === 1) {
            return null;
        }

        return 'http://dbpedia.org/resource/'.$title;
    }

    /**
     * @param  array<string, array{value: string}>|null  $binding
     * @return array{dbpedia: ?string, abstract: ?string, operator: ?string, opened: ?string, thumbnail: ?string}|null
     */
    public static function normalizeBinding(?array $binding): ?array
    {
        if (empty($binding)) {
            return null;
        }

        return [
            'dbpedia' => $binding['dbpedia']['value'] ?? null,
            'abstract' => $binding['abstract']['value'] ?? null,
            'operator' => $binding['operator']['value'] ?? null,
            'opened' => $binding['opened']['value'] ?? null,
            'thumbnail' => isset($binding['thumbnail']['value'])
                ? preg_replace('#^http://#', 'https://', $binding['thumbnail']['value'])
                : null,
        ];
    }
}
