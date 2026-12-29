<?php

declare(strict_types = 1);

namespace GrommasDietz\Sudo\Tests\Integration;

use GrommasDietz\Sudo\Exception\SudoRequiredException;
use GrommasDietz\Sudo\Tests\Support\SudoTestCase;
use Kirby\Cms\App;
use Kirby\Filesystem\Dir;
use Kirby\Filesystem\F;

/**
 * The playground as a site in English and German. A change compares with
 * the stored value of the language it is made in, both in Kirby's update
 * hooks and when the Panel saves changes. The site's `apikey` field is not
 * translated, and the strict `balance` field of the ledger is.
 */
final class MultilingualTest extends SudoTestCase
{
    public function testAChangeComparesWithTheLanguageItIsMadeIn(): void
    {
        $kirby = $this->multilingual();
        $sudo = $this->unlock($this->signIn());

        $ledger = $kirby->page('ledger');
        self::assertSame('ledger-balance-4711', $ledger?->content('en')->get('balance')->value());
        self::assertSame('kassenbuch-saldo-4711', $ledger?->content('de')->get('balance')->value());

        // The German value submitted again in German is no change.
        $ledger?->update(['balance' => 'kassenbuch-saldo-4711', 'notes' => 'TEST-notizen'], 'de');

        // The English value in German is one, and the strict field needs its unlock.
        $this->assertRefused(fn () => $kirby->page('ledger')?->update(['balance' => 'ledger-balance-4711'], 'de'));
        $this->assertRefused(fn () => $kirby->page('ledger')?->update(['balance' => 'kassenbuch-saldo-4711'], 'en'));

        $sudo->unlock('password', self::PASSWORD, ['page:ledger']);
        $page = $kirby->page('ledger')?->update(['balance' => 'TEST-saldo'], 'de');

        self::assertSame('TEST-saldo', $page?->content('de')->get('balance')->value());
        self::assertSame('ledger-balance-4711', $page?->content('en')->get('balance')->value());
    }

    public function testAnUntranslatedFieldIsProtectedInEveryLanguage(): void
    {
        $kirby = $this->multilingual();
        $this->signIn();

        // Kirby keeps untranslated fields out of a secondary language, so
        // the German update cannot change the key.
        $kirby->site()->update(['notes' => 'TEST-notizen', 'apikey' => 'TEST-attacker'], 'de');
        self::assertSame('TEST-notizen', $kirby->site()->content('de')->get('notes')->value());

        $this->assertRefused(fn () => $kirby->site()->update(['apikey' => 'TEST-attacker'], 'en'));

        foreach (['en', 'de'] as $language) {
            self::assertSame('playground-api-key-4711', $kirby->site()->content($language)->get('apikey')->value());
        }
    }

    public function testSavingChangesComparesWithTheLanguageOfTheRequest(): void
    {
        // [language, submitted balance, status in sudo mode without the strict unlock]
        $cases = [
            'the German value in German' => ['de', 'kassenbuch-saldo-4711', 200],
            'the English value in German' => ['de', 'ledger-balance-4711', 423],
            'the English value in English' => ['en', 'ledger-balance-4711', 200],
            'the German value in English' => ['en', 'kassenbuch-saldo-4711', 423],
        ];

        foreach ($cases as $case => [$language, $balance, $status]) {
            $this->multilingual(
                path: 'api/pages/ledger/changes/save',
                query: ['language' => $language],
                method: 'POST',
                body: ['balance' => $balance],
            );
            $this->unlock($this->signIn());

            self::assertSame($status, $this->api('pages/ledger/changes/save', 'POST')['code'], $case);
        }
    }

    public function testSavingAnUntranslatedFieldInGermanChangesNothing(): void
    {
        $kirby = $this->multilingual(
            path: 'api/site/changes/save',
            query: ['language' => 'de'],
            method: 'POST',
            body: ['apikey' => 'TEST-attacker', 'notes' => 'TEST-notizen'],
        );
        $this->signIn();

        // The German notes save. Kirby leaves the untranslated key out.
        self::assertSame(200, $this->api('site/changes/save', 'POST')['code']);

        $changes = $kirby->site()->version('changes')->read('de') ?? [];
        self::assertSame('TEST-notizen', $changes['notes'] ?? null);
        self::assertArrayNotHasKey('apikey', $changes);
    }

    public function testTheGermanViewLosesItsProtectedValues(): void
    {
        $this->multilingual(path: 'panel/pages/ledger', query: ['language' => 'de', '_referrer' => 'pages/ledger']);
        $sudo = $this->unlock($this->signIn());

        $view = $this->panel('pages/ledger')['view'];
        $json = json_encode($view, JSON_THROW_ON_ERROR);

        self::assertSame('sudo', $view['props']['tab']['columns'][0]['fields']['balance']['type']);
        self::assertStringNotContainsString('kassenbuch-saldo-4711', $json);
        self::assertStringNotContainsString('ledger-balance-4711', $json);
        self::assertSame('Öffentliche Notizen', $view['props']['versions']['latest']['notes']);

        $sudo->unlock('password', self::PASSWORD, ['page:ledger']);

        self::assertSame('kassenbuch-saldo-4711', $this->panel('pages/ledger')['view']['props']['versions']['latest']['balance']);
    }

    /**
     * Boots the playground in English and German. The content of the
     * single-language playground becomes the English translation, and the
     * site and the ledger get a German one.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     */
    private function multilingual(string|null $path = null, array $query = [], string $method = 'GET', array $body = []): App
    {
        $languages = [
            ['code' => 'en', 'name' => 'English', 'default' => true],
            ['code' => 'de', 'name' => 'Deutsch'],
        ];

        $kirby = $path === null
            ? $this->boot(props: ['options' => ['languages' => true], 'languages' => $languages])
            : $this->boot(props: [
                'path' => $path,
                'languages' => $languages,
                'options' => ['languages' => true, 'api' => ['csrf' => self::CSRF]],
                'request' => [
                    'method' => $method,
                    'query' => ['_json' => '1', 'csrf' => self::CSRF, ...$query],
                    'body' => $body,
                ],
            ]);

        $content = $kirby->root('content');

        foreach (Dir::index($content, true) as $file) {
            $absolute = $content . '/' . $file;

            if (str_ends_with($file, '.txt') && preg_match('~\.[a-z]{2}\.txt$~', $file) !== 1) {
                rename($absolute, substr($absolute, 0, -4) . '.en.txt');
            }
        }

        F::write($content . '/site.de.txt', "Title: Spielwiese\n\n----\n\nNotes: Öffentliche Notizen\n");
        F::write($content . '/ledger/ledger.de.txt', "Title: Kassenbuch\n\n----\n\nBalance: kassenbuch-saldo-4711\n\n----\n\nNotes: Öffentliche Notizen\n");

        return $kirby;
    }

    private function assertRefused(\Closure $update): void
    {
        try {
            $update();
            self::fail('A locked or strict field must not change.');
        } catch (SudoRequiredException) {
            $this->addToAssertionCount(1);
        }
    }
}
