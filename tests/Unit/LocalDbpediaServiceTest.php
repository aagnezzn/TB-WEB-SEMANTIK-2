<?php

namespace Tests\Unit;

use App\Services\ExternalSparqlService;
use App\Services\LocalDbpediaService;
use Tests\TestCase;

class LocalDbpediaServiceTest extends TestCase
{
    public function test_reads_operator_and_thumbnail_from_local_ttl(): void
    {
        $result = (new LocalDbpediaService)->enrichment('APT-0024');

        $this->assertSame('http://dbpedia.org/resource/Ngurah_Rai_International_Airport', $result['dbpedia']);
        $this->assertSame('Angkasa Pura', $result['operator']);
        $this->assertStringStartsWith('https://commons.wikimedia.org/', $result['thumbnail']);
    }

    public function test_redirect_linked_airport_has_thumbnail(): void
    {
        $result = (new LocalDbpediaService)->enrichment('apt-0121');

        $this->assertSame("http://dbpedia.org/resource/Soekarno\u{2013}Hatta_International_Airport", $result['dbpedia']);
        $this->assertNotNull($result['thumbnail']);
    }

    public function test_takes_first_of_multiple_operators(): void
    {
        $directory = sys_get_temp_dir().'/local-dbpedia-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.'/links.ttl', "af:APT-0001 owl:sameAs <http://dbpedia.org/resource/Test_Airport> .\n");
        file_put_contents($directory.'/dbpedia-all.ttl', implode("\n", [
            '@prefix dbr: <http://dbpedia.org/resource/> .',
            'dbr:Test_Airport dbo:iataLocationIdentifier "TST" ;',
            ' dbo:operator dbr:First_Operator , dbr:Second_Operator ;',
            ' dbo:thumbnail <http://commons.wikimedia.org/wiki/Special:FilePath/Test.jpg?width=300> .',
        ]));

        $result = (new LocalDbpediaService($directory))->enrichment('APT-0001');

        $this->assertSame('First Operator', $result['operator']);
        $this->assertSame('https://commons.wikimedia.org/wiki/Special:FilePath/Test.jpg?width=300', $result['thumbnail']);

        array_map('unlink', glob($directory.'/*'));
        rmdir($directory);
    }

    public function test_unknown_airport_returns_null(): void
    {
        $this->assertNull((new LocalDbpediaService)->enrichment('APT-9999'));
    }

    public function test_wikipedia_link_maps_to_dbpedia_resource(): void
    {
        $this->assertSame(
            'http://dbpedia.org/resource/Soekarno-Hatta_International_Airport',
            ExternalSparqlService::resourceIriFromWikipediaLink('https://en.wikipedia.org/wiki/Soekarno-Hatta_International_Airport')
        );
        $this->assertSame(
            "http://dbpedia.org/resource/Soekarno\u{2013}Hatta_International_Airport",
            ExternalSparqlService::resourceIriFromWikipediaLink('https://en.wikipedia.org/wiki/Soekarno%E2%80%93Hatta_International_Airport')
        );
        $this->assertNull(ExternalSparqlService::resourceIriFromWikipediaLink('https://hubud.kemenhub.go.id/bandara/455'));
        $this->assertNull(ExternalSparqlService::resourceIriFromWikipediaLink('https://en.wikipedia.org/wiki/Bad>Title'));
    }
}
