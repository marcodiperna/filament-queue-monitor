# marcodiperna/filament-queue-monitor

[English](README.md) · **Italiano**

Code, job falliti e batch di Laravel nel pannello [Filament](https://filamentphp.com).

Legge le **tabelle standard** del driver database di Laravel — `jobs`, `failed_jobs`,
`job_batches`: quello che vedi è quello che vede il worker. In più tiene uno storico delle
esecuzioni, attivo di default, in una tabella sua; l'operatore si attiva solo se serve.

| Pagina | Cosa mostra | Azioni |
|---|---|---|
| **Job in coda** | job in attesa, in esecuzione e programmati, con tentativi e orari | ricerca per job, elimina uno o i selezionati |
| **Job falliti** | job, coda, prima riga dell'errore; nel dettaglio eccezione completa, connessione e payload | ricerca per job o errore, riprova (singolo, selezionati, tutti), elimina, svuota |
| **Batch** | avanzamento, job totali e falliti, stato, chi l'ha avviato | ricerca per nome |
| **Storico** | ogni esecuzione: esito, durata, tentativo, errore | ricerca per job, filtri per stato, job, operatore e giorno, elimina i selezionati |

Le voci di menu di Job in coda, Job falliti e Batch mostrano un contatore quando non sono
vuote (per i batch, quelli non conclusi). Job in coda e
Storico hanno in testa le statistiche: quanti job aspettano e da quanto il più vecchio; per
lo storico esecuzioni, falliti, durata media e tempo di lavoro delle ultime 24 ore, con
l'andamento degli ultimi giorni (7, configurabili).

## Requisiti

- PHP 8.2+
- Laravel 12 o 13
- Filament 5
- coda con driver `database` (`QUEUE_CONNECTION=database`)

## Installazione

```bash
composer require marcodiperna/filament-queue-monitor
```

Nel pannello:

```php
use MarcoDiPerna\FilamentQueueMonitor\QueueMonitorPlugin;

->plugins([
    QueueMonitorPlugin::make()
        ->navigationGroup('Sistema')
        ->authorize(fn ($user) => $user?->can('gestire sistema')),
])
```

> Senza `authorize()` le pagine sono aperte a **chiunque entri nel pannello**. In
> produzione conviene sempre limitarle.

Non usi i batch? Mostra solo le pagine che ti servono:

```php
QueueMonitorPlugin::make()->pages(['queued', 'failed', 'history'])
```

## Opzioni

| Metodo | Default | |
|---|---|---|
| `navigationGroup(string\|Closure\|null)` | nessuno | gruppo di menu |
| `navigationSort(int)` | `90` | posizione della prima voce; le altre seguono (+1, +2, +3) |
| `pages(array)` | tutte | quali pagine mostrare: `queued`, `failed`, `batches`, `history` (quest'ultima solo con lo storico attivo) |
| `navigationIcons(queued:, failed:, batches:, history:)` | Heroicons | icone delle voci, anche solo alcune |
| `authorize(Closure)` | tutti | riceve l'utente collegato, restituisce `bool` |
| `formatJobNameUsing(Closure)` | classe senza namespace | riceve il nome completo del job (`$name`) |
| `formatOperatorUsing(Closure)` | attributo `operator.name_attribute` (`name`) | riceve il modello utente (`$user`) |
| `hideQueueColumn()` | visibile | per chi usa una coda sola |
| `groupRecordActions(bool)` | `true` | azioni di riga nel menu a tre puntini di Filament; `false` le mostra affiancate |
| `bulkActions(bool)` | `true` | azioni multiple (elimina, riprova selezionati) su tutte le pagine; `false` le toglie, insieme alle caselle di selezione |
| `modifyErrorModalUsing(Closure)` | — | ritocca la modale dell'errore; riceve e restituisce l'`Action` |
| `resource(string $page, string $class)` | — | sostituisce una pagina (`queued`, `failed`, `batches`, `history`) con una sottoclasse dell'app |

## Storico e operatore

Due funzioni che si governano dalla configurazione e non dal plugin, perché devono girare
anche nel worker, dove i pannelli Filament non si caricano:

```dotenv
QUEUE_MONITOR_HISTORY=true          # default; una riga per ogni esecuzione, pagina Storico
QUEUE_MONITOR_KEEP_DAYS=7           # pulizia giornaliera delle righe più vecchie
QUEUE_MONITOR_STATS_DAYS=7          # giorni dell'andamento nelle statistiche
QUEUE_MONITOR_PRUNE_BATCHES=true    # default; i batch conclusi si puliscono con lo storico
QUEUE_MONITOR_TRACK_OPERATOR=true   # chi ha avviato il job
```

**Storico.** Laravel cancella un job appena finisce: senza storico non si sa se il backup di
stanotte è girato. Il pacchetto crea la tabella `queue_monitor_runs` con il normale
`php artisan migrate` e la ripulisce ogni giorno (`model:prune` nello scheduler), senza mai
scendere sotto i giorni delle statistiche. `QUEUE_MONITOR_HISTORY=false` lo spegne, insieme
alla sua tabella e alla sua pagina.

**Batch.** Laravel non svuota mai `job_batches`. Il pacchetto schedula ogni giorno
`queue:prune-batches` per i batch conclusi e annullati, dopo tanti giorni quanti ne tiene lo
storico: così un batch e le esecuzioni che dicono chi l'ha avviato se ne vanno insieme. I
batch non conclusi restano. `QUEUE_MONITOR_PRUNE_BATCHES=false` li conserva.

**Operatore.** L'id dell'utente collegato entra nel payload al momento del dispatch, quando la
sessione c'è ancora. I job accodati da un job in esecuzione ereditano l'operatore del padre,
così un'intera catena resta attribuita a chi ha premuto il bottone. Compare in Code, Job
falliti e Storico; nei batch, se lo storico è attivo. I job partiti senza utente (scheduler,
comandi) si leggono come *Sistema*; un batch le cui esecuzioni non sono più nello storico
mostra un trattino.

Il nome si legge dall'attributo `name`, che in Laravel c'è sempre. Se gli utenti hanno anche
il cognome, `operator.name_attribute` nella configurazione indica la colonna o l'accessor da
mostrare (ad esempio `fullName`). Per formati più elaborati c'è `formatOperatorUsing()`.

```php
// config/queue-monitor.php
'operator' => [
    // ...
    'name_attribute' => 'fullName',
],
```

Per personalizzare il resto (nome della chiave nel payload, modello utente, attributo del
nome, tabella):

```bash
php artisan vendor:publish --tag=filament-queue-monitor-config
php artisan vendor:publish --tag=filament-queue-monitor-migrations   # solo per modificare la tabella
```

## Personalizzare una pagina

Ogni pagina è una normale resource Filament: per cambiarne colonne, filtri o azioni si
estende e si registra al suo posto.

```php
use MarcoDiPerna\FilamentQueueMonitor\Resources\FailedJobs\FailedJobResource;

class FailedJobs extends FailedJobResource
{
    public static function table(Table $table): Table
    {
        return parent::table($table)->defaultPaginationPageOption(50);
    }
}

QueueMonitorPlugin::make()->resource('failed', FailedJobs::class)
```

Il pacchetto non ha template né stili propri: usa solo componenti di Filament, quindi tema,
colori e personalizzazioni del pannello valgono anche qui.

## Traduzioni

Italiano e inglese inclusi; si segue `app.locale`. Per modificarle:

```bash
php artisan vendor:publish --tag=filament-queue-monitor-translations
```

## Test

```bash
composer install
composer test
```

I test girano su un'app Laravel di prova creata da
[Orchestra Testbench](https://packages.tools/testbench), con SQLite in memoria.
La CI li ripete su Laravel 12 e 13.

## Licenza

MIT
