<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ControlPanel\ActionRegistry;
use App\Support\ControlPanel\Projects;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Gerald's service key (GERALD_SERVICE_TOKEN) and opening a session by folder.
 * The key opens projects / session / resume and nothing else, is off when unset,
 * and is logged with no user and via = 'gerald'. The owner's account token keeps
 * working everywhere, exactly as before. SSH is faked; the wrappers' argv is asserted.
 */
class GeraldKeyTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-gerald-service-key-not-real';

    private const SESSION = '553979ad-2d64-4276-bcdf-b13fecd335bc';

    private User $owner;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->token = $this->owner->mintApiToken();

        config()->set('control_panel.shortcut.gerald_token', self::KEY);
        config()->set('control_panel.projects', [
            'hub' => ['label' => 'HUB', 'dir' => 'C:\Users\binar\Documents\HUB'],
            'controlpanel' => ['label' => 'ControlPanel', 'dir' => 'c:\Users\binar\Documents\websites\ControlPanel'],
            'studio' => ['label' => 'Studio', 'dir' => 'C:\Users\binar\Documents\websites\Studio'],
            'music' => ['label' => 'Music', 'dir' => 'C:\Users\binar\Documents\websites\Studio\generators\Music'],
            'cafe' => ['label' => 'Cafe', 'dir' => null],
            'date-night' => 'Date Night',
        ]);
    }

    private function gerald(): static
    {
        return $this->withHeader('X-Api-Token', self::KEY);
    }

    private function fakeRecentAll(): void
    {
        Process::fake(function ($process) {
            $command = (array) $process->command;
            if (! str_ends_with((string) ($command[0] ?? ''), '/win-recent-all-claude.sh')) {
                return Process::result(output: 'SUCCESS');
            }

            return Process::result(output: json_encode(['skipped' => 0, 'sessions' => [
                ['id' => self::SESSION, 'title' => 'Gerald build', 'updated' => '2026-12-30T10:00:00Z', 'remote' => true, 'running' => false, 'reconnectable' => false, 'project' => 'hub'],
            ]]));
        });
    }

    // ---- the key: what it opens ---------------------------------------------

    public function test_the_key_lists_projects(): void
    {
        $this->gerald()->getJson('/api/shortcut/projects')
            ->assertOk()
            ->assertJson(['ok' => true, 'projects' => ['Cafe', 'ControlPanel', 'Date Night', 'HUB', 'Music', 'Studio']]);
    }

    public function test_the_key_starts_a_session_and_is_logged_as_gerald(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB'])
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'Starting a Claude session in HUB.']);

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub']);
        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.launch-claude', 'arg' => 'hub', 'user_id' => null, 'via' => 'gerald']);
    }

    public function test_the_key_resumes_a_session_and_is_logged_as_gerald(): void
    {
        $this->fakeRecentAll();

        $this->gerald()->postJson('/api/shortcut/resume', ['session' => self::SESSION])
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'Resuming "Gerald build" in HUB.']);

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub', self::SESSION]);
        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.resume-claude', 'user_id' => null, 'via' => 'gerald']);
    }

    public function test_the_key_works_as_a_bearer_and_with_pasted_whitespace(): void
    {
        $this->withHeader('Authorization', 'Bearer '.self::KEY)->getJson('/api/shortcut/projects')->assertOk();
        $this->withHeader('X-Api-Token', ' '.self::KEY."\n")->getJson('/api/shortcut/projects')->assertOk();
    }

    // ---- the key: what it does not open -------------------------------------

    public function test_the_key_is_refused_on_every_other_route(): void
    {
        Process::fake();

        foreach ([
            ['post', '/api/shortcut/wake?pc=gemini'],
            ['post', '/api/shortcut/sleep?pc=gemini'],
            ['get', '/api/shortcut/status?pc=gemini'],
            ['get', '/api/shortcut/recent'],
            ['get', '/api/shortcut/running'],
            ['post', '/api/shortcut/end?pid=1234'],
        ] as [$method, $uri]) {
            $this->gerald()->{$method.'Json'}($uri)
                ->assertStatus(401)
                ->assertJson(['ok' => false, 'error' => 'unauthorized'])
                ->assertJsonPath('message', "Gerald's key only opens Claude sessions.");
        }

        Process::assertNothingRan();
        $this->assertDatabaseCount('action_logs', 0);
    }

    public function test_the_key_does_not_open_the_dashboard(): void
    {
        $this->gerald()->get('/dashboard')->assertRedirect('/login');
        $this->gerald()->postJson('/actions/win.sleep')->assertStatus(401);
    }

    public function test_the_key_is_off_when_unset_or_blank(): void
    {
        Process::fake();

        foreach (['', '   ', null] as $off) {
            config()->set('control_panel.shortcut.gerald_token', $off);

            $this->gerald()->getJson('/api/shortcut/projects')
                ->assertStatus(401)
                ->assertJsonPath('message', fn (string $m) => str_contains($m, 'not valid'));
            $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB'])->assertStatus(401);
        }

        // An empty header never matches an empty key.
        config()->set('control_panel.shortcut.gerald_token', '');
        $this->withHeader('X-Api-Token', '')->getJson('/api/shortcut/projects')->assertStatus(401);

        Process::assertNothingRan();
    }

    public function test_a_near_miss_of_the_key_is_refused(): void
    {
        $this->withHeader('X-Api-Token', self::KEY.'x')->getJson('/api/shortcut/projects')->assertStatus(401);
        $this->withHeader('X-Api-Token', substr(self::KEY, 0, -1))->getJson('/api/shortcut/projects')->assertStatus(401);
        $this->withHeader('X-Api-Token', strtoupper(self::KEY))->getJson('/api/shortcut/projects')->assertStatus(401);
    }

    public function test_the_key_is_still_lan_only(): void
    {
        $this->gerald()->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->getJson('/api/shortcut/projects')
            ->assertStatus(403);
    }

    // ---- the owner's account token is unchanged -----------------------------

    public function test_the_owner_token_still_opens_every_verb_and_is_logged_to_the_owner(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->withHeader('X-Api-Token', $this->token)->postJson('/api/shortcut/sleep?pc=gemini')
            ->assertOk()->assertJson(['ok' => true, 'message' => 'Putting Gemini to sleep.']);
        $this->withHeader('X-Api-Token', $this->token)->postJson('/api/shortcut/wake?pc=gemini')->assertOk();
        $this->withHeader('X-Api-Token', $this->token)->getJson('/api/shortcut/status?pc=gemini')->assertOk();
        $this->withHeader('X-Api-Token', $this->token)->postJson('/api/shortcut/session', ['project' => 'HUB'])
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.sleep', 'user_id' => $this->owner->id, 'via' => null]);
        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.launch-claude', 'user_id' => $this->owner->id, 'via' => null]);
        $this->assertDatabaseMissing('action_logs', ['via' => 'gerald']);
    }

    public function test_the_owner_token_works_the_same_with_the_key_switched_off(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);
        config()->set('control_panel.shortcut.gerald_token', '');

        $this->withHeader('X-Api-Token', $this->token)->postJson('/api/shortcut/sleep?pc=gemini')->assertOk();
        $this->withHeader('X-Api-Token', $this->token)->getJson('/api/shortcut/projects')->assertOk();
    }

    public function test_a_wrong_token_still_says_not_valid(): void
    {
        $this->withHeader('X-Api-Token', 'cp_nope')->postJson('/api/shortcut/sleep?pc=gemini')
            ->assertStatus(401)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'not valid'));
    }

    // ---- opening by folder ---------------------------------------------------

    /** @return array<string, array{0: string, 1: string}> */
    public static function foldersThatMatch(): array
    {
        return [
            'exact folder' => ['C:\Users\binar\Documents\HUB', 'hub'],
            'a subfolder' => ['C:\Users\binar\Documents\HUB\drafts\old', 'hub'],
            'trailing slash' => ['C:\Users\binar\Documents\HUB\\', 'hub'],
            'forward slashes' => ['C:/Users/binar/Documents/HUB/drafts', 'hub'],
            'mixed and doubled slashes' => ['C:\Users/binar\\\\Documents/HUB', 'hub'],
            'other case' => ['c:\USERS\Binar\documents\hub', 'hub'],
            'config in lower case drive' => ['C:\Users\binar\Documents\websites\ControlPanel\app', 'controlpanel'],
            'a worktree inside the project' => ['C:\Users\binar\Documents\websites\ControlPanel\.claude\worktrees\x', 'controlpanel'],
            'nearest parent wins' => ['C:\Users\binar\Documents\websites\Studio\generators\Music\out', 'music'],
            'the parent itself' => ['C:\Users\binar\Documents\websites\Studio\generators', 'studio'],
        ];
    }

    #[DataProvider('foldersThatMatch')]
    public function test_a_folder_opens_its_project($dir, $key): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => $dir])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('action.arg', $key);

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', $key]);
    }

    /** @return array<string, array{0: string}> */
    public static function foldersThatDoNot(): array
    {
        return [
            'a worktree sibling' => ['C:\Users\binar\Documents\websites\ControlPanel-worktree'],
            'a prefix sibling' => ['C:\Users\binar\Documents\HUB2\drafts'],
            'an unlisted folder' => ['C:\Users\binar\Documents\websites\Gerald'],
            'a parent of a project' => ['C:\Users\binar\Documents'],
            'another drive' => ['D:\Users\binar\Documents\HUB'],
        ];
    }

    #[DataProvider('foldersThatDoNot')]
    public function test_a_folder_no_project_lists_is_refused($dir): void
    {
        Process::fake();

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => $dir, 'project' => 'HUB'])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => "That folder isn't in any ControlPanel project."]);

        Process::assertNothingRan();
        $this->assertDatabaseCount('action_logs', 0);
    }

    /** @return array<string, array{0: string}> */
    public static function notFolders(): array
    {
        return [
            'relative' => ['Documents\HUB'],
            'dot dot' => ['C:\Users\binar\Documents\HUB\..\websites\Gerald'],
            'dot dot onto a project' => ['C:\Users\binar\Documents\websites\Gerald\..\..\HUB'],
            'unc share' => ['\\\\server\share\HUB'],
            'control characters' => ["C:\\Users\\binar\\Documents\\HUB\n".'calc'],
            'drive only' => ['C:\\'],
        ];
    }

    #[DataProvider('notFolders')]
    public function test_a_malformed_folder_is_refused($dir): void
    {
        Process::fake();

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => $dir])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);

        Process::assertNothingRan();
    }

    public function test_a_project_without_a_folder_is_never_matched_by_folder(): void
    {
        Process::fake();

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => 'C:\Users\binar\Documents\websites\Cafe'])
            ->assertStatus(422);

        Process::assertNothingRan();
    }

    public function test_a_blank_folder_falls_back_to_the_project(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => '  ', 'project' => 'Date Night'])
            ->assertOk()
            ->assertJsonPath('action.arg', 'date-night');
    }

    public function test_the_owner_token_can_open_by_folder_too(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->withHeader('X-Api-Token', $this->token)
            ->postJson('/api/shortcut/session', ['dir' => 'C:\Users\binar\Documents\HUB'])
            ->assertOk()
            ->assertJsonPath('action.arg', 'hub');

        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.launch-claude', 'user_id' => $this->owner->id, 'via' => null]);
    }

    public function test_the_real_config_lists_every_launchable_project_with_its_folder(): void
    {
        $projects = (require base_path('config/control_panel.php'))['projects'];
        config()->set('control_panel.projects', $projects);

        foreach ($projects as $key => $project) {
            $this->assertIsArray($project, $key);
            $this->assertArrayHasKey('label', $project, $key);
            $this->assertArrayHasKey('dir', $project, $key);
        }

        // Spot-check the folder map against the real list.
        $this->assertSame('hub', Projects::keyForDir('C:\Users\binar\Documents\HUB\drafts'));
        $this->assertSame('music', Projects::keyForDir('c:/users/binar/documents/websites/studio/generators/music'));
        $this->assertSame('northerncall-v2', Projects::keyForDir('C:\Users\binar\Documents\websites\NorthernCall_v2'));
        $this->assertNull(Projects::keyForDir('C:\Users\binar\Documents\websites\Gerald'));
    }

    // ---- gerald_message: a fresh session that briefs itself ------------------

    public function test_a_gerald_message_number_goes_to_the_wrapper_as_gerald_n_and_nothing_else(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => 'C:\Users\binar\Documents\HUB\drafts', 'gerald_message' => 42])
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'Starting a Claude session in HUB.'])
            ->assertJsonPath('action.action_id', 'win.launch-claude-gerald')
            ->assertJsonPath('action.arg', 'hub')
            ->assertJsonPath('action.arg2', 'gerald-42');

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub', 'gerald-42']);
        Process::assertRanTimes(fn ($p) => true, 1);
        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.launch-claude-gerald', 'arg' => 'hub', 'arg2' => 'gerald-42', 'user_id' => null, 'via' => 'gerald']);
    }

    public function test_a_gerald_message_works_by_project_name_and_as_a_digit_string(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'Date Night', 'gerald_message' => '999999999'])
            ->assertOk()
            ->assertJsonPath('action.arg2', 'gerald-999999999');

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'date-night', 'gerald-999999999']);
    }

    // Laravel's TrimStrings runs on every request, so whitespace around the digits is
    // gone before the check; what reaches the wrapper is rebuilt from the integer.
    public function test_whitespace_around_a_gerald_message_is_trimmed_by_laravel(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_message' => " 42\n"])
            ->assertOk()
            ->assertJsonPath('action.arg2', 'gerald-42');
    }

    /** @return array<string, array{0: mixed}> */
    public static function badGeraldMessages(): array
    {
        return [
            'zero' => [0],
            'negative' => [-5],
            'too big' => [1000000000],
            'a float' => [4.2],
            'true' => [true],
            'leading zero' => ['042'],
            'letters' => ['12a'],
            'shell text' => ['42; calc'],
            'an array' => [[42]],
            'words' => ['Deploy Hearth now'],
        ];
    }

    #[DataProvider('badGeraldMessages')]
    public function test_a_malformed_gerald_message_is_refused_and_nothing_runs($bad): void
    {
        Process::fake();

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_message' => $bad])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'gerald_message must be a whole number from 1 to 999999999.']);

        Process::assertNothingRan();
        $this->assertDatabaseCount('action_logs', 0);
    }

    public function test_the_owner_token_may_not_send_a_gerald_message(): void
    {
        Process::fake();

        $this->withHeader('X-Api-Token', $this->token)
            ->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_message' => 42])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'gerald_message is only for Gerald.']);

        Process::assertNothingRan();
    }

    public function test_a_blank_gerald_message_is_a_plain_launch(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        foreach ([null, ''] as $blank) {
            $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_message' => $blank])
                ->assertOk()
                ->assertJsonPath('action.action_id', 'win.launch-claude')
                ->assertJsonPath('action.arg2', null);
        }

        // And the owner's plain launch is unchanged: no second argument at all.
        $this->withHeader('X-Api-Token', $this->token)->postJson('/api/shortcut/session', ['project' => 'HUB'])->assertOk();
        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub']);
        Process::assertNotRan(fn ($p) => count($p->command) > 2);
    }

    public function test_a_gerald_message_never_rides_on_a_resume(): void
    {
        $this->fakeRecentAll();

        $this->gerald()->postJson('/api/shortcut/resume', ['session' => self::SESSION, 'gerald_message' => 42])
            ->assertOk()
            ->assertJsonPath('action.action_id', 'win.resume-claude');

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub', self::SESSION]);
        Process::assertNotRan(fn ($p) => in_array('gerald-42', $p->command, true));
    }

    public function test_a_gerald_launch_is_refused_while_start_session_is_switched_off(): void
    {
        Process::fake();
        config()->set('control_panel.disabled', ['win.launch-claude']);

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_message' => 42])
            ->assertStatus(403)
            ->assertJsonPath('ok', false);

        Process::assertNothingRan();
    }

    public function test_the_gerald_launch_is_not_a_dashboard_card(): void
    {
        $action = app(ActionRegistry::class)->find('win.launch-claude-gerald');

        $this->assertNotNull($action);
        $this->assertTrue($action->hidden);
        $this->assertSame('gerald-message', $action->argKind2);
    }

    // ---- gerald_waiting: a fresh session that begins a "Waiting on you" item --

    public function test_a_waiting_key_goes_to_the_wrapper_as_waiting_key_and_nothing_else(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        $this->gerald()->postJson('/api/shortcut/session', ['dir' => 'C:\Users\binar\Documents\HUB', 'gerald_waiting' => 'spotify-app'])
            ->assertOk()
            ->assertJson(['ok' => true, 'message' => 'Starting a Claude session in HUB.'])
            ->assertJsonPath('action.action_id', 'win.launch-claude-waiting')
            ->assertJsonPath('action.arg', 'hub')
            ->assertJsonPath('action.arg2', 'waiting-spotify-app');

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub', 'waiting-spotify-app']);
        Process::assertRanTimes(fn ($p) => true, 1);
        $this->assertDatabaseHas('action_logs', ['action_id' => 'win.launch-claude-waiting', 'arg' => 'hub', 'arg2' => 'waiting-spotify-app', 'user_id' => null, 'via' => 'gerald']);
    }

    public function test_the_shortest_and_longest_waiting_keys_work(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        foreach (['a1', '4-', str_repeat('k', 80)] as $key) {
            $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_waiting' => $key])
                ->assertOk()
                ->assertJsonPath('action.arg2', 'waiting-'.$key);
        }
    }

    /** @return array<string, array{0: mixed}> */
    public static function badWaitingKeys(): array
    {
        return [
            'one character' => ['a'],
            'too long' => [str_repeat('k', 81)],
            'leading dash' => ['-spotify'],
            'capitals' => ['Spotify-app'],
            'underscore' => ['spotify_app'],
            'a space' => ['spotify app'],
            'a newline inside' => ["spotify\napp"],
            'an accent' => ['spotifé'],
            'shell text' => ['spotify; calc'],
            'a quote' => ['spotify"app'],
            'a subshell' => ['$(calc)'],
            'a number' => [42],
            'true' => [true],
            'an array' => [['spotify-app']],
        ];
    }

    #[DataProvider('badWaitingKeys')]
    public function test_a_malformed_waiting_key_is_refused_and_nothing_runs($bad): void
    {
        Process::fake();

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_waiting' => $bad])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'gerald_waiting must be 2 to 80 lowercase letters, digits and dashes, starting with a letter or digit.']);

        Process::assertNothingRan();
        $this->assertDatabaseCount('action_logs', 0);
    }

    public function test_the_registry_checks_the_waiting_key_again(): void
    {
        $registry = app(ActionRegistry::class);
        $action = $registry->find('win.launch-claude-waiting');

        $this->assertNotNull($action);
        $this->assertTrue($action->hidden);
        $this->assertSame('waiting-spotify-app', $registry->validateArg2($action, 'waiting-spotify-app'));
        foreach ([null, '', 'spotify-app', 'waiting-', "waiting-spotify-app\n", 'waiting-a;calc', 'gerald-42'] as $bad) {
            try {
                $registry->validateArg2($action, $bad);
                $this->fail('Accepted: '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_owner_token_may_not_send_a_waiting_key(): void
    {
        Process::fake();

        $this->withHeader('X-Api-Token', $this->token)
            ->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_waiting' => 'spotify-app'])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'gerald_waiting is only for Gerald.']);

        Process::assertNothingRan();
    }

    public function test_a_waiting_key_and_a_message_together_are_refused(): void
    {
        Process::fake();

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_message' => 42, 'gerald_waiting' => 'spotify-app'])
            ->assertStatus(422)
            ->assertJson(['ok' => false, 'message' => 'Send gerald_message or gerald_waiting, not both.']);

        Process::assertNothingRan();
    }

    public function test_a_blank_waiting_key_is_a_plain_launch(): void
    {
        Process::fake(['*' => Process::result(output: 'SUCCESS')]);

        foreach ([null, '', '  '] as $blank) {
            $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_waiting' => $blank])
                ->assertOk()
                ->assertJsonPath('action.action_id', 'win.launch-claude')
                ->assertJsonPath('action.arg2', null);
        }
        Process::assertNotRan(fn ($p) => count($p->command) > 2);
    }

    public function test_a_waiting_key_never_rides_on_a_resume(): void
    {
        $this->fakeRecentAll();

        $this->gerald()->postJson('/api/shortcut/resume', ['session' => self::SESSION, 'gerald_waiting' => 'spotify-app'])
            ->assertOk()
            ->assertJsonPath('action.action_id', 'win.resume-claude');

        Process::assertRan(fn ($p) => $p->command === [config('control_panel.bin').'/win-launch-claude.sh', 'hub', self::SESSION]);
        Process::assertNotRan(fn ($p) => in_array('waiting-spotify-app', $p->command, true));
    }

    public function test_a_waiting_launch_is_refused_while_start_session_is_switched_off(): void
    {
        Process::fake();
        config()->set('control_panel.disabled', ['win.launch-claude']);

        $this->gerald()->postJson('/api/shortcut/session', ['project' => 'HUB', 'gerald_waiting' => 'spotify-app'])
            ->assertStatus(403)
            ->assertJsonPath('ok', false);

        Process::assertNothingRan();
    }
}
