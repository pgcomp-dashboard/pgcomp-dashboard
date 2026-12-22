<?php

namespace App\Domain\Lattes;

use App\Domain\Lattes\Exceptions\InvalidXml;
use App\Domain\Lattes\Exceptions\UnreadableLattesFile;
use App\Enums\ProductionSource;
use App\Enums\PublisherType;
use App\Models\Publishers;
use App\Services\PublisherService;
use DOMDocument;
use Exception;
use GuzzleHttp\Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Str;
use ZipArchive;

class LattesZipXml
{
    protected $clientHttp;

    protected function __construct(protected string $storagePath, protected PublisherService $publisherService)
    {
        $this->clientHttp = new Client;
        $this->publisherService = $publisherService;
    }

    /**
     * @return array{
     *     lattes_id: string,
     *     lattes_updated_at: Carbon,
     *     productions: array<int, array{
     *          source: string,
     *          title: string,
     *          year: string,
     *          publisher_id: string,
     *          publisher_type: string,
     *          doi: string,
     *          nature: string,
     *          sequence_number: string
     *      }>
     * }
     * @throws InvalidXml
     */
    public static function extractProductions(string $storagePath): array
    {
        $loadXml = new static($storagePath, app(PublisherService::class));
        $xml = $loadXml->loadFile();
        $lattesUpdatedAt = "{$xml->attributes()['DATA-ATUALIZACAO']}{$xml->attributes()['HORA-ATUALIZACAO']}";
        $data = [
            'lattes_id' => (string)$xml->attributes()['NUMERO-IDENTIFICADOR'],
            'name' => (string)$xml->{'DADOS-GERAIS'}->attributes()['NOME-COMPLETO'],
            'lattes_updated_at' => Carbon::createFromFormat('dmYHis', $lattesUpdatedAt),
            'productions' => [],
        ];

        $productions = $xml->{'PRODUCAO-BIBLIOGRAFICA'}->{'ARTIGOS-PUBLICADOS'}->{'ARTIGO-PUBLICADO'} ?? [];
        /** @var SimpleXMLElement $item */
        foreach ($productions as $item) {
            $doi = (string)$item->{'DADOS-BASICOS-DO-ARTIGO'}->attributes()['DOI'];
            $doi = trim($doi);
            $doi = $doi ? "http://dx.doi.org/$doi" : null;
            $title = $loadXml->normalizeText((string)$item->{'DADOS-BASICOS-DO-ARTIGO'}->attributes()['TITULO-DO-ARTIGO']);
            $year = (string)$item->{'DADOS-BASICOS-DO-ARTIGO'}->attributes()['ANO-DO-ARTIGO'];
            $rawHomePageData = (string)$item->{'DADOS-BASICOS-DO-ARTIGO'}->attributes()['HOME-PAGE-DO-TRABALHO'];
            $home_page = "";
            $rawHomePageData = trim($rawHomePageData);
            if (!empty($rawHomePageData)){
                // Strips [] from "[data]" and "[data1][data2]"
                $cleanContent = trim($rawHomePageData, '[]');
                if (strpos($cleanContent, '][') !== false) {
                    //If it contains multiple parts "[url][doi]", split and take the first
                    $parts = explode('][', $cleanContent);
                    $result = $parts[0];
                } else {
                    $result = $cleanContent;
                }
                $home_page = str_ireplace(['http://https://','http://http://'], 'https://', $result);
                $home_page = str_ireplace('doi:', 'http://dx.doi.org/', $home_page);
            }
            $issn = (string)$item->{'DETALHAMENTO-DO-ARTIGO'}->attributes()['ISSN'];
            $publisher_name = $loadXml->normalizeText((string)$item->{'DETALHAMENTO-DO-ARTIGO'}->attributes()['TITULO-DO-PERIODICO-OU-REVISTA']);
            $nature = (string)$item->{'DADOS-BASICOS-DO-ARTIGO'}->attributes()['NATUREZA'];
            $sequence_number = (string)$item->attributes()['SEQUENCIA-PRODUCAO'];
            $publisher_id = null;
            $publisher_type = PublisherType::JOURNAL->value;
            $source = ProductionSource::XML->value;

            if ($issn) {
                $issn = Str::of($issn)->trim()->remove('-')->value();

                // 1. Try to find an APPROVED publisher first (by ISSN or Name)
                $publisher = Publishers::onlyApproved()
                    ->whereHas('issns', function ($q) use ($issn) {
                        $q->where('issn', $issn);
                    })->first();

                if (!$publisher && $publisher_name) {
                    $publisher = Publishers::onlyApproved()->where('name', $publisher_name)->first();
                }

                // 2. If not found, look for ANY publisher (including pending)
                if (!$publisher) {
                    $publisher = Publishers::whereHas('issns', function ($q) use ($issn) {
                        $q->where('issn', $issn);
                    })->first();

                    if (!$publisher && $publisher_name) {
                        $publisher = Publishers::where('name', $publisher_name)->first();
                    }
                }

                // 3. If still not found, create a new pending one
                if (!$publisher && $publisher_name) {
                    $publisher = Publishers::create([
                        'name' => $publisher_name,
                        'publisher_type' => PublisherType::JOURNAL->value,
                        'is_approved' => false
                    ]);
                    $publisher->issns()->create(['issn' => $issn]);
                }

                $publisher_id = $publisher?->id;
            }

            $production = compact('home_page', 'source', 'title', 'year', 'publisher_id', 'publisher_type', 'doi', 'nature', 'sequence_number');
            $data['productions'][] = $production;
        }

        $productions = $xml->{'PRODUCAO-BIBLIOGRAFICA'}->{'TRABALHOS-EM-EVENTOS'}->{'TRABALHO-EM-EVENTOS'} ?? [];
        /** @var SimpleXMLElement $item */
        foreach ($productions as $item) {
            $sequence = $item->attributes()['SEQUENCIA-PRODUCAO'];
            //error_log($sequence);
            $doi = (string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['DOI'];
            $doi = trim($doi);
            $doi = $doi ? "http://dx.doi.org/$doi" : null;
            $title = $loadXml->normalizeText((string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['TITULO-DO-TRABALHO']);
            //error_log($title);
            $year = (string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['ANO-DO-TRABALHO'];
            $issn = (string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['ISSN'];
            $isbn = (string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['ISBN'];
            $rawHomePageData = (string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['HOME-PAGE-DO-TRABALHO'];
            $home_page = "";
            $rawHomePageData = trim($rawHomePageData);
            if (!empty($rawHomePageData)){
                // Strips [] from "[data]" and "[data1][data2]"
                $cleanContent = trim($rawHomePageData, '[]');
                if (strpos($cleanContent, '][') !== false) {
                    //If it contains multiple parts "[url][doi]", split and take the first
                    $parts = explode('][', $cleanContent);
                    $result = $parts[0];
                } else {
                    $result = $cleanContent;
                }
                $home_page = str_ireplace(['http://https://','http://http://'], 'https://', $result);
                $home_page = str_ireplace('doi:', 'http://dx.doi.org/', $home_page);
            }
            $conferenceName = $loadXml->normalizeText((string)$item->{'DETALHAMENTO-DO-TRABALHO'}->attributes()['NOME-DO-EVENTO']);
            $nature = (string)$item->{'DADOS-BASICOS-DO-TRABALHO'}->attributes()['NATUREZA'];
            $sequence_number = (string)$item->attributes()['SEQUENCIA-PRODUCAO'];
            $publisher_id = null;
            $publisher_type = PublisherType::CONFERENCE->value;
            $source = ProductionSource::XML->value;

            if ($conferenceName) {
                $publisher = $loadXml->publisherService->findPublisherByConferenceName($conferenceName);
                $publisher_id = $publisher?->id;
            }

            if(!$publisher_id){
                //error_log("Looking on doi api");
                //[$acronym, $name] = $loadXml->getConferenceInfoFromDOI($doi);
                $conferenceInfo = $loadXml->getConferenceInfoFromDOI($doi);
                if($conferenceInfo){
                    $acronym = $conferenceInfo['conference_acronym'];
                    $name = $conferenceInfo['conference_name'];

                    // 1. Try to find an APPROVED publisher first
                    $publisher = $acronym ? Publishers::onlyApproved()->where('initials', $acronym)->first() : null;
                    if (!$publisher) {
                        $publisher = Publishers::onlyApproved()->where('name', $name)->first();
                    }

                    // 2. If not found, look for ANY publisher
                    if (!$publisher) {
                        $publisher = $acronym ? Publishers::where('initials', $acronym)->first() : null;
                        if (!$publisher) {
                            $publisher = Publishers::where('name', $name)->first();
                        }
                    }

                    // 3. Create new if still not found
                    if (!$publisher && ($name || $acronym)) {
                        $publisher = Publishers::create([
                            'name' => $name ?? $conferenceName,
                            'initials' => $acronym,
                            'publisher_type' => PublisherType::CONFERENCE->value,
                            'is_approved' => false
                        ]);
                    }

                    $publisher_id = $publisher?->id;
                }

                if (!$publisher_id && $conferenceName) {
                    // Final check for ANY publisher by name before creating
                    $publisher = Publishers::where('name', $conferenceName)->first();

                    if (!$publisher) {
                        $publisher = Publishers::create([
                            'name' => $conferenceName,
                            'publisher_type' => PublisherType::CONFERENCE->value,
                            'is_approved' => false
                        ]);
                    }
                    $publisher_id = $publisher->id;
                }
            }

            $production = compact('home_page', 'source','title', 'year', 'publisher_id', 'publisher_type', 'doi', 'nature', 'sequence_number', 'issn', 'isbn');
            $data['productions'][] = $production;
        }

        return $data;
    }

    /**
     * @throws UnreadableLattesFile
     */
    private function loadFile(): SimpleXMLElement
    {
        $mimeType = Storage::mimeType($this->storagePath);
        if ($mimeType === 'application/zip') {
            $file = $this->extractXmlFromZip();
        } elseif (in_array($mimeType, ['application/xml', 'text/xml'])) {
            $file = Storage::get($this->storagePath);
        } else {
            throw new UnreadableLattesFile("Invalid MIME type {$mimeType}.");
        }
        //$this->validate($file);

        // Sem os erros internos, o aviso do libxml vira ErrorException no Laravel e o XML
        // malformado não chega a ser tratado como arquivo ilegível.
        $oldUseInternalErrors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($file);
        libxml_clear_errors();
        libxml_use_internal_errors($oldUseInternalErrors);

        if ($xml === false) {
            throw new UnreadableLattesFile('Malformed XML.');
        }

        return $xml;
    }

    /**
     * @throws UnreadableLattesFile
     */
    private function extractXmlFromZip(): ?string
    {
        $zip = new ZipArchive();
        if ($zip->open(Storage::path($this->storagePath)) !== true) {
            throw new UnreadableLattesFile('Invalid Zip file.');
        }
        $fileCount = $zip->numFiles;
        if($fileCount > 1) {
            throw new UnreadableLattesFile('Multiple files in Zip.');
        } elseif ($fileCount < 1) {
            throw new UnreadableLattesFile('No files in Zip.');
        }
        $filename = $zip->getNameIndex(0);
        $file = $zip->getFromName($filename);
        $zip->close();
        if (empty($file)) {
            throw new UnreadableLattesFile('File is empty.');
        }

        return $file;
    }

    /**
     * @throws InvalidXml
     */
    private function validate(string $file): void
    {
        $xml = new DOMDocument();
        $xml->loadXML($file);

        $xsdPath = app_path('Domain/Lattes/xml_cvbase_src_main_resources_CurriculoLattes2022.xsd');

        $oldUseInternalErrors = libxml_use_internal_errors(true);
        $isValid = $xml->schemaValidate($xsdPath);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($oldUseInternalErrors);


        if (!$isValid) {
            throw new InvalidXml($errors);
        }
    }

    private function removeYear($text)
    {
        if (!$text)
            return null;

        // Remove 4-digit years (e.g., 2020)
        $text = preg_replace('/(?<!\d)(19|20)\d{2}(?!\d)/', '', $text);

        // Remove shortened years like '20
        $text = preg_replace("/'\d{2}\b/", '', $text);

        // Clean extra spaces
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    private function removerNumerosExtenso($texto) {

    // CARDINAIS - Português
    $cardinais_pt = [
        "zero","um","uma","dois","duas","tres","três","quatro","cinco","seis","sete",
        "oito","nove","dez","onze","doze","treze","catorze","quatorze","quinze",
        "dezesseis","dezasseis","dezessete","dezoito","dezenove",
        "vinte","trinta","quarenta","cinquenta","sessenta",
        "setenta","oitenta","noventa","cem","cento","duzentos",
        "trezentos","quatrocentos","quinhentos","seiscentos",
        "setecentos","oitocentos","novecentos","mil","milhao","milhão",
        "milhoes","milhões","bilhao","bilhão","bilhoes","bilhões"
    ];

    // ORDINAIS - Português
    $ordinais_pt = [
        "primeiro","primeira","segundo","segunda","terceiro","terceira",
        "quarto","quarta","quinto","quinta","sexto","sexta",
        "setimo","sétimo","setima","sétima","oitavo","oitava",
        "nono","nona","decimo","décimo","decima","décima",
        "vigesimo","vigésimo","vigesima","vigésima",
        "trigesimo","trigésimo","centesimo","centésimo",
        "milesimo","milésimo"
    ];

    // CARDINAIS - Inglês
    $cardinais_en = [
        "zero","one","two","three","four","five","six","seven","eight","nine",
        "ten","eleven","twelve","thirteen","fourteen","fifteen",
        "sixteen","seventeen","eighteen","nineteen",
        "twenty","thirty","forty","fifty","sixty",
        "seventy","eighty","ninety",
        "hundred","thousand","million","billion"
    ];

    // ORDINAIS - Inglês
    $ordinais_en = [
        "first","second","third","fourth","fifth","sixth","seventh",
        "eighth","ninth","tenth","eleventh","twelfth","thirteenth",
        "fourteenth","fifteenth","sixteenth","seventeenth",
        "eighteenth","nineteenth",
        "twentieth","thirtieth","fortieth","fiftieth",
        "sixtieth","seventieth","eightieth","ninetieth",
        "hundredth","thousandth","millionth","billionth"
    ];

    $periods = [
        "annual",
        "monthly",
        "estendido",
        "companion",
    ];

    //Ordinais numeros

    // Junta tudo
    $todos = array_merge(
        $cardinais_pt,
        $ordinais_pt,
        $cardinais_en,
        $ordinais_en,
        $periods
    );
    // Cria regex dinâmica
    $padrao = '/\b(' . implode('|', $todos) . ')\b/iu';

    // Remove do texto
    $texto = preg_replace($padrao, '', $texto);
    $texto = preg_replace('/\b\d+(?:st|nd|rd|th)\b/', '', $texto);
    $texto = preg_replace('/\b(?=[MDCLXVI])M{0,4}(CM|CD|D?C{0,3})(X[CL]|L?X{0,3})(I[XV]|V?I{0,3})\b/iu', '', $texto);

    // Remove espaços duplicados
    return trim(preg_replace('/\s+/', ' ', $texto));
}


    private function getConferenceInfoFromDOI($doi) {
        $url = "https://api.crossref.org/works/doi/{$doi}";

        try {
            $response = $this->clientHttp->get($url, ['query' => []]);
        } catch (Exception $e) {
            //throw new Exception("CrossRef API Error: " . $e->getMessage());
            return null;
        }
        //$encodedDoi = urlencode($doi);
        //error_log("got a response from doi api");
        $data = json_decode($response->getBody(), true);

        if (!isset($data['message'])) {
            return null;
        }

        $message = $data['message'];

        $conferenceName = $message['event']['name'] ?? null;
        $conferenceAcronym = $message['event']['acronym'] ?? null;

        // Remove year from both fields
        $conferenceName = $this->removeYear($conferenceName);
        $conferenceName = $this->removerNumerosExtenso($conferenceName);
        if (preg_match('/\(([^)]+)\)/', $conferenceName, $match)) {
            if(!$conferenceAcronym){
                $conferenceAcronym = $match[1];
                $conferenceName = preg_replace('/\(([^)]+)\)/', '', $conferenceName);
            }
        }
        $conferenceAcronym = $this->removeYear($conferenceAcronym);
        $conferenceAcronym = $this->removerNumerosExtenso($conferenceAcronym);

        //error_log($conferenceAcronym." - ". $conferenceName);

        return [
            'conference_name' => $conferenceName,
            'conference_acronym' => $conferenceAcronym,
        ];
    }

    private function normalizeText(?string $text): ?string
    {
        if (empty($text)) {
            return $text;
        }

        // Decode HTML entities (e.g., &#769;)
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Normalize to NFC (Composed) to convert combining marks to single characters
        if (class_exists('\Normalizer')) {
            return \Normalizer::normalize($decoded, \Normalizer::FORM_C);
        }

        return $decoded;
    }

    /**
     * @return array{
     *     lattes_id: string,
     *     projects: list<array{
     *         name: string,
     *         home_page: string|null,
     *         start_year: int,
     *         end_year: int|null,
     *         status: string|null,
     *         nature: string|null,
     *         workload: int|null,
     *         role: string,
     *     }>
     * }
     */
    public static function extractProjects(string $storagePath): array
    {
        $loadXml = new static($storagePath, app(PublisherService::class));
        $xml = $loadXml->loadFile();

        $data = [
            'lattes_id' => (string) $xml->attributes()['NUMERO-IDENTIFICADOR'],
            'projects' => [],
        ];

        $participations = $xml->xpath(
            'DADOS-GERAIS/ATUACOES-PROFISSIONAIS/ATUACAO-PROFISSIONAL'
            .'/ATIVIDADES-DE-PARTICIPACAO-EM-PROJETO/PARTICIPACAO-EM-PROJETO'
        ) ?: [];

        foreach ($participations as $participation) {
            // O XSD deixa uma participação listar vários projetos; ler só o primeiro perdia 17 dos 50 de um CV real.
            foreach ($participation->{'PROJETO-DE-PESQUISA'} ?? [] as $project) {
                $parsed = $loadXml->parseProject($project, $participation, $data['lattes_id']);
                if ($parsed !== null) {
                    $data['projects'][] = $parsed;
                }
            }
        }

        return $data;
    }

    /**
     * @return array{name: string, home_page: string|null, start_year: int, end_year: int|null,
     *     status: string|null, nature: string|null, workload: int|null, role: string}|null
     */
    private function parseProject(SimpleXMLElement $project, SimpleXMLElement $participation, string $ownerLattesId): ?array
    {
        $attrs = $project->attributes();
        $name = $this->normalizeText((string) $attrs['NOME-DO-PROJETO']);
        if (! $name) {
            return null;
        }

        $endYear = (string) $attrs['ANO-FIM'];

        return [
            'name' => $name,
            'home_page' => (string) $attrs['HOME-PAGE-DO-PROJETO'] ?: null,
            'start_year' => (int) $attrs['ANO-INICIO'],
            'end_year' => $endYear ? (int) $endYear : null,
            'status' => (string) $attrs['SITUACAO'] ?: null,
            'nature' => (string) $attrs['NATUREZA'] ?: null,
            'workload' => (int) $participation->attributes()['CARGA-HORARIA-SEMANAL'] ?: null,
            'role' => $this->projectRole($project, $ownerLattesId),
        ];
    }

    // FLAG-RESPONSAVEL marca quem coordena, que pode ser outra pessoa da equipe (#342).
    private function projectRole(SimpleXMLElement $project, string $ownerLattesId): string
    {
        // Responsáveis de fora costumam vir sem NRO-ID-CNPQ; sem o id do CV, '' casaria com eles.
        if ($ownerLattesId === '') {
            return 'Integrante';
        }

        foreach ($project->{'EQUIPE-DO-PROJETO'}->{'INTEGRANTES-DO-PROJETO'} ?? [] as $member) {
            $attrs = $member->attributes();
            if ((string) $attrs['NRO-ID-CNPQ'] === $ownerLattesId && (string) $attrs['FLAG-RESPONSAVEL'] === 'SIM') {
                return 'Coordenador';
            }
        }

        return 'Integrante';
    }

    /**
     * Prêmios e títulos do currículo (DADOS-GERAIS/PREMIOS-TITULOS), como estão no XML.
     * Quem decide o que é válido é o importador (App\Services\LattesAwardImporter).
     *
     * @return array{
     *     lattes_id: string,
     *     awards: list<array{title: string, title_en: string, promoter: string, year: string}>
     * }
     * @throws UnreadableLattesFile arquivo que não é XML nem ZIP com um único arquivo
     */
    public static function extractAwards(string $storagePath): array
    {
        $loadXml = new static($storagePath, app(PublisherService::class));
        $xml = $loadXml->loadFile();

        $data = [
            'lattes_id' => trim((string) $xml->attributes()['NUMERO-IDENTIFICADOR']),
            'awards' => [],
        ];

        foreach ($xml->{'DADOS-GERAIS'}->{'PREMIOS-TITULOS'}->{'PREMIO-TITULO'} ?? [] as $item) {
            $attrs = $item->attributes();
            $data['awards'][] = [
                'title' => trim((string) $loadXml->normalizeText((string) $attrs['NOME-DO-PREMIO-OU-TITULO'])),
                'title_en' => trim((string) $loadXml->normalizeText((string) $attrs['NOME-DO-PREMIO-OU-TITULO-INGLES'])),
                'promoter' => trim((string) $loadXml->normalizeText((string) $attrs['NOME-DA-ENTIDADE-PROMOTORA'])),
                'year' => trim((string) $attrs['ANO-DA-PREMIACAO']),
            ];
        }

        return $data;
    }

    /**
     * @return array{
     *     talks: list<array{title: string, event: string, year: int, country: string, institution: string, city: string, url: string}>,
     *     reviews: list<array{type: string, venue: string, role: string, year: int, country: string, period: ?string}>
     * }
     */
    public static function extractInternationalization(string $storagePath): array
    {
        $reader = new static($storagePath, app(PublisherService::class));
        $xml = $reader->loadFile();

        return [
            'talks' => $reader->extractInternationalTalks($xml),
            'reviews' => InternationalReviewActivities::extract($xml),
        ];
    }

    private function extractInternationalTalks(SimpleXMLElement $xml): array
    {
        $presentations = $xml->{'PRODUCAO-TECNICA'}->{'DEMAIS-TIPOS-DE-PRODUCAO-TECNICA'}->{'APRESENTACAO-DE-TRABALHO'} ?? [];
        $events = $xml->{'DADOS-COMPLEMENTARES'}->{'PARTICIPACAO-EM-EVENTOS-CONGRESSOS'} ?? null;
        $participations = $events?->children() ?? [];
        $talks = [];

        foreach ([$presentations, $participations] as $entries) {
            foreach ($entries as $entry) {
                $talk = $this->parseInternationalTalk($entry);
                if ($talk !== null) {
                    $talks[] = $talk;
                }
            }
        }

        return $talks;
    }

    /** @return array{title: string, event: string, year: int, country: string, institution: string, city: string, url: string}|null */
    private function parseInternationalTalk(SimpleXMLElement $entry): ?array
    {
        $basic = $entry->xpath('./*[starts-with(name(), "DADOS-BASICOS-")]')[0] ?? null;
        $detail = $entry->xpath('./*[starts-with(name(), "DETALHAMENTO-")]')[0] ?? null;
        if ($basic === null) {
            return null;
        }

        $nature = Str::lower(Str::ascii(trim((string) $basic['NATUREZA'])));
        $type = Str::lower(Str::ascii(Str::squish((string) $basic['TIPO-PARTICIPACAO'])));
        $form = Str::lower(trim((string) $basic['FORMA-PARTICIPACAO']));
        $isTalk = $entry->getName() === 'APRESENTACAO-DE-TRABALHO'
            ? in_array($nature, ['conferencia', 'palestra'], true)
            : in_array($type, ['apresentacao oral', 'palestra', 'conferencia'], true);

        if (! $isTalk || $form === 'ouvinte') {
            return null;
        }

        $country = Str::squish((string) $basic['PAIS']);
        $countryKey = Str::lower(Str::ascii($country));
        $hasForeignCountry = ! in_array($countryKey, ['', 'brasil', 'brazil', 'br', 'bra', 'nao informado', 'unknown'], true);
        $event = Str::squish((string) $this->normalizeText((string) ($detail['NOME-DO-EVENTO'] ?? '')));
        $eventEnglish = Str::squish((string) $this->normalizeText((string) ($detail['NOME-DO-EVENTO-INGLES'] ?? '')));
        $hasInternationalName = preg_match('/\b(?:internacional(?:es)?|internacionais|international(?:e?s)?|mundiais|mundial(?:es)?|world (?:congress|conference|symposium|forum))\b/iu', "$event $eventEnglish") === 1;
        if (! $hasForeignCountry && ! $hasInternationalName) {
            return null;
        }

        $title = Str::squish((string) $this->normalizeText((string) $basic['TITULO']));
        if ($title === '') {
            $title = Str::squish((string) $this->normalizeText((string) $basic['TITULO-INGLES']));
        }
        $year = trim((string) $basic['ANO']);
        if ($title === '' || ! ctype_digit($year) || (int) $year < 1900 || (int) $year > now()->year) {
            return null;
        }

        return [
            'title' => $title,
            'event' => $event !== '' ? $event : $eventEnglish,
            'year' => (int) $year,
            'country' => $country,
            'institution' => Str::squish((string) ($detail['NOME-INSTITUICAO'] ?? $detail['INSTITUICAO-PROMOTORA'] ?? '')),
            'city' => Str::squish((string) ($detail['CIDADE-DO-EVENTO'] ?? $detail['CIDADE-DA-APRESENTACAO'] ?? '')),
            'url' => trim((string) $basic['HOME-PAGE-DO-TRABALHO']),
        ];
    }
}
