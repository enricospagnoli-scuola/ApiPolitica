<?php
/**
 * api_politica.php
 * Ministero dei Rapporti con il Parlamento
 * Feed RSS Parser — produce JSON da fonti ufficiali
 */

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=300'); // Cache 5 minuti

// ─── Configurazione Feed RSS ───────────────────────────────────────────────
$feeds = [
    [
        'id'     => 'ansa_politica',
        'nome'   => 'ANSA — Politica',
        'url'    => 'https://www.ansa.it/sito/notizie/politica/politica_rss.xml',
        'icona'  => '📰',
    ],
    [
        'id'     => 'repubblica',
        'nome'   => 'la Repubblica — Politica',
        'url'    => 'https://www.repubblica.it/rss/politica/rss2.0.xml',
        'icona'  => '🗞️',
    ],
    [
        'id'     => 'corriere',
        'nome'   => 'Corriere della Sera — Politica',
        'url'    => 'https://www.corriere.it/dynamic-feed/rss/section/Politica/index.xml',
        'icona'  => '📋',
    ],
];

// ─── Funzione: Fetch & Parse RSS ───────────────────────────────────────────
function fetchFeed(array $feed): array {
    $ctx = stream_context_create([
        'http' => [
            'timeout'        => 8,
            'user_agent'     => 'DashboardPolitica/1.0 (Ministero Rapporti Parlamento)',
            'follow_location'=> true,
        ],
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
        ],
    ]);

    $xml_raw = @file_get_contents($feed['url'], false, $ctx);

    if ($xml_raw === false) {
        return [
            'id'      => $feed['id'],
            'nome'    => $feed['nome'],
            'icona'   => $feed['icona'],
            'stato'   => 'errore',
            'errore'  => 'Servizio momentaneamente non disponibile',
            'notizie' => [],
        ];
    }

    // Soppresso warnings di XML malformato
    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($xml_raw, 'SimpleXMLElement', LIBXML_NOCDATA);

    if ($xml === false) {
        return [
            'id'      => $feed['id'],
            'nome'    => $feed['nome'],
            'icona'   => $feed['icona'],
            'stato'   => 'errore',
            'errore'  => 'Formato feed non valido o irraggiungibile',
            'notizie' => [],
        ];
    }

    $notizie = [];
    $items   = $xml->channel->item ?? $xml->entry ?? [];

    foreach ($items as $item) {
        // Gestione namespace Atom (entry) vs RSS (item)
        $ns_content = $item->children('http://purl.org/rss/1.0/modules/content/');
        $ns_media   = $item->children('http://search.yahoo.com/mrss/');

        $titolo      = trim((string)($item->title ?? ''));
        $link        = trim((string)($item->link ?? $item->id ?? ''));
        $descrizione = trim(strip_tags((string)($item->description ?? $item->summary ?? '')));
        $data_raw    = trim((string)($item->pubDate ?? $item->updated ?? $item->published ?? ''));
        
        // Normalizza data
        $timestamp = $data_raw ? strtotime($data_raw) : null;
        $data_iso  = $timestamp ? date('c', $timestamp) : null;
        $data_it   = $timestamp ? strftime('%d/%m/%Y %H:%M', $timestamp) : 'Data non disponibile';

        if (empty($titolo)) continue;

        // Tronca descrizione a 200 caratteri
        if (mb_strlen($descrizione) > 200) {
            $descrizione = mb_substr($descrizione, 0, 200) . '…';
        }

        $notizie[] = [
            'titolo'      => $titolo,
            'link'        => $link,
            'descrizione' => $descrizione,
            'data_iso'    => $data_iso,
            'data_it'     => $data_it,
            'timestamp'   => $timestamp,
        ];

        if (count($notizie) >= 10) break; // Max 10 notizie per fonte
    }

    return [
        'id'      => $feed['id'],
        'nome'    => $feed['nome'],
        'icona'   => $feed['icona'],
        'stato'   => 'ok',
        'notizie' => $notizie,
    ];
}

// ─── Parametro: fonte specifica o tutte ───────────────────────────────────
$fonte_richiesta = $_GET['fonte'] ?? 'tutte';
$risultati       = [];

foreach ($feeds as $feed) {
    if ($fonte_richiesta === 'tutte' || $fonte_richiesta === $feed['id']) {
        $risultati[] = fetchFeed($feed);
    }
}

// ─── Output JSON ──────────────────────────────────────────────────────────
echo json_encode([
    'successo'    => true,
    'aggiornato'  => date('c'),
    'aggiornato_it' => date('d/m/Y H:i:s'),
    'fonti'       => $risultati,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
