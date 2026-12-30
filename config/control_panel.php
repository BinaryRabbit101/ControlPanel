<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Wrapper-script directory (on the mini-PC)
    |--------------------------------------------------------------------------
    | Root-owned scripts that the app invokes via sudo (see provisioning/).
    | The app NEVER composes a shell string — it only calls these fixed paths.
    */
    'bin' => env('CP_BIN_DIR', '/opt/controlpanel/bin'),

    /*
    |--------------------------------------------------------------------------
    | Network
    |--------------------------------------------------------------------------
    | allowed_cidrs is defense-in-depth on top of the LAN-only UFW rule.
    | WoL magic packets are sent to the subnet-directed broadcast address.
    */
    'network' => [
        'allowed_cidrs' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('CP_ALLOWED_CIDRS', '192.168.0.0/24,127.0.0.1/32,::1/128'))
        ))),
        'broadcast' => env('CP_WOL_BROADCAST', '192.168.0.255'),
        'wol_port' => (int) env('CP_WOL_PORT', 9),
        // After a magic packet, ping the PC every `wake_ping_every` seconds
        // for up to `wake_wait` seconds before calling the wake a failure.
        // 45 s keeps a failed wake inside the iPhone Shortcut's ~60 s timeout; nginx fastcgi_read_timeout must stay above wake_wait (see provisioning/nginx).
        'wake_wait' => (int) env('CP_WAKE_WAIT', 45),
        'wake_ping_every' => (int) env('CP_WAKE_PING_EVERY', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Windows PC (the machine controlled over SSH / woken via WoL)
    |--------------------------------------------------------------------------
    | host/user are used by the on-box wrapper scripts via config.env; the MAC
    | is used by the pure-PHP Wake-on-LAN handler.
    */
    'windows' => [
        'host' => env('CP_WIN_HOST', '192.168.0.100'),
        'user' => env('CP_WIN_USER', 'binar'),
        'mac' => env('CP_WIN_MAC', '00:00:00:00:00:00'),
    ],

    /*
    |--------------------------------------------------------------------------
    | iOS Shortcut API (routes/api.php)
    |--------------------------------------------------------------------------
    | Each account's API token (Profile → "API token") unlocks exactly three
    | verbs: wake, sleep, status. The required `pc` parameter picks the
    | machine from `pcs` (its wake/sleep/ping actions and the name the reply
    | speaks); a missing or unknown `pc` is refused with a 422.
    */
    'shortcut' => [
        'pcs' => [
            'gemini' => ['wake' => 'win.wake', 'sleep' => 'win.sleep', 'ping' => 'win.ping', 'name' => 'Gemini'],
            'franklin' => ['wake' => 'franklin.wake', 'sleep' => 'franklin.sleep', 'ping' => 'franklin.ping', 'name' => 'Franklin'],
        ],

        // Gerald's own service key (websites\Gerald, same box), sent as the same
        // X-Api-Token header. It opens Claude sessions only: GET projects, POST
        // session, POST resume. Every other verb refuses it with a 401. Calls made
        // with it are logged with no user and via = 'gerald'. Empty = off.
        'gerald_token' => env('GERALD_SERVICE_TOKEN', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Site allowlist (for mini.deploy / mini.rebuild-cache)
    |--------------------------------------------------------------------------
    | The ONLY values accepted as the "site" argument. Validated in Laravel AND
    | re-validated inside the wrapper script.
    */
    'sites' => [
        'Navigation',
        'LittlePocketMeseum',
        'SingularCoalescence',
        'AiCampaignManager',
        'Budget',
        'ControlPanel',
        'StoryCampaign',
        'NorthernCall_v2',
        'PasswordVault',
    ],

    /*
    |--------------------------------------------------------------------------
    | VSCode projects for win.launch-claude
    |--------------------------------------------------------------------------
    | key => [label, dir]. The key is passed to the wrapper, which triggers a
    | Windows Scheduled Task named "LaunchClaudeSession_<key>" on the interactive
    | desktop (that task runs `claude --remote-control` in the project dir).
    | `dir` is a copy of that task's -Dir (read 2026-12-30), used only to map
    | a folder to a project (POST /api/shortcut/session `dir`); it is never
    | sent to Windows. null = no task on Gemini to read it from. Keep it in
    | step with the task when a project moves. Read through
    | App\Support\ControlPanel\Projects, not directly.
    */
    'projects' => [
        'adventures' => ['label' => 'Adventures', 'dir' => 'C:\Users\binar\OneDrive\Documents\Claude\Projects\Adventures'],
        'ai-campaign-manager' => ['label' => 'AiCampaignManager', 'dir' => 'C:\Users\binar\Documents\websites\AiCampaignManager'],
        'artwork' => ['label' => 'Artwork', 'dir' => 'C:\Users\binar\Documents\websites\Studio\generators\Artwork'],
        'audiobook' => ['label' => 'Audiobook', 'dir' => 'C:\Users\binar\Documents\websites\Studio\generators\Audiobook'],
        'budget' => ['label' => 'Budget', 'dir' => 'C:\Users\binar\Documents\websites\Budget'],
        'cadence' => ['label' => 'Cadence', 'dir' => 'C:\Users\binar\Documents\websites\Cadence'],
        'cafe' => ['label' => 'Cafe', 'dir' => null],
        'charlotte' => ['label' => 'Charlotte', 'dir' => 'C:\Users\binar\OneDrive\Documents\Claude\Projects\Stories\Charlotte'],
        'coloringbook' => ['label' => 'ColoringBook', 'dir' => 'C:\Users\binar\Documents\ColoringBook'],
        'controlpanel' => ['label' => 'ControlPanel', 'dir' => 'C:\Users\binar\Documents\websites\ControlPanel'],
        'date-night' => ['label' => 'Date Night', 'dir' => 'C:\Users\binar\Documents\websites\DateNight'],
        'dead-quiet' => ['label' => 'Dead Quiet', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\dead-quiet'],
        'dnd' => ['label' => 'DnD', 'dir' => 'C:\Users\binar\Documents\DnD\project'],
        'duet' => ['label' => 'Duet', 'dir' => 'C:\Users\binar\Documents\websites\Duet'],
        'farm-world' => ['label' => 'Farm World', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\farm-world'],
        'gifts' => ['label' => 'Gifts', 'dir' => 'C:\Users\binar\OneDrive\Documents\Claude\Projects\Gifts'],
        'hazard-rally' => ['label' => 'Hazard Rally', 'dir' => 'C:\Users\binar\Documents\websites\HazardRally'],
        'hatchlings' => ['label' => 'Hatchlings', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\Hatchlings'],
        'hearth' => ['label' => 'Hearth', 'dir' => 'C:\Users\binar\Documents\websites\Hearth'],
        'hub' => ['label' => 'HUB', 'dir' => 'C:\Users\binar\Documents\HUB'],
        'kitchen' => ['label' => 'Kitchen', 'dir' => 'C:\Users\binar\Documents\websites\Kitchen'],
        'lifeboat' => ['label' => 'Lifeboat', 'dir' => 'C:\Users\binar\Documents\Lifeboat'],
        'littlepocketmeseum' => ['label' => 'LittlePocketMeseum', 'dir' => 'C:\Users\binar\Documents\websites\LittlePocketMeseum'],
        'magic-deck-builder' => ['label' => 'Magic Deck Builder', 'dir' => 'C:\Users\binar\OneDrive\Documents\Claude\Projects\Magic Deck Builder'],
        'mantel' => ['label' => 'Mantel', 'dir' => 'C:\Users\binar\Documents\websites\Mantel'],
        'memo' => ['label' => 'Memo', 'dir' => 'C:\Users\binar\Documents\websites\Memo'],
        'milerage' => ['label' => 'MileRage', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\MileRage'],
        'mini-pc' => ['label' => 'mini-pc', 'dir' => 'C:\Users\binar\Documents\mini-pc'],
        'models' => ['label' => 'Models', 'dir' => 'C:\Users\binar\Documents\websites\Studio\generators\Models'],
        'mods-nercodancer' => ['label' => 'mods-nercodancer', 'dir' => 'C:\Users\binar\AppData\Local\NecroDancer\mods'],
        'music' => ['label' => 'Music', 'dir' => 'C:\Users\binar\Documents\websites\Studio\generators\Music'],
        'nailspin' => ['label' => 'Spinner', 'dir' => 'C:\Users\binar\Documents\websites\NailSpin'],
        'navigation' => ['label' => 'Navigation', 'dir' => 'C:\Users\binar\Documents\websites\Navigation'],
        'night-harvest' => ['label' => 'night-harvest', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\night-harvest'],
        'northerncall-v2' => ['label' => 'NorthernCall_v2', 'dir' => 'C:\Users\binar\Documents\websites\northerncall_v2'],
        'passwordvault' => ['label' => 'PasswordVault', 'dir' => 'C:\Users\binar\Documents\websites\PasswordVault'],
        'powershell' => ['label' => 'powershell', 'dir' => 'C:\Users\binar\Documents\powershell'],
        'reminders' => ['label' => 'Reminders', 'dir' => 'C:\Users\binar\Documents\websites\Reminders'],
        'scriptables' => ['label' => 'Scriptables', 'dir' => 'C:\Users\binar\OneDrive\Documents\Claude\Projects\Scriptables'],
        'singular-coalescence' => ['label' => 'SingularCoalescence', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\singular-coalescence'],
        'skullkeep' => ['label' => 'SkullKeep', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\SkullKeep'],
        'spray-clean' => ['label' => 'Spray Clean', 'dir' => 'C:\Users\binar\Documents\Godot\v4.5.1\spray-clean'],
        'story-campaign' => ['label' => 'StoryCampaign', 'dir' => 'C:\Users\binar\Documents\websites\StoryCampaign'],
        'studio' => ['label' => 'Studio', 'dir' => 'C:\Users\binar\Documents\websites\Studio'],
        'tatertot' => ['label' => 'TaterTot', 'dir' => 'C:\Users\binar\OneDrive\Documents\Claude\Projects\TaterTot'],
        'test' => ['label' => 'Test', 'dir' => 'C:\Users\binar\Documents\websites\Test'],
        'the-corgi-squad' => ['label' => 'The Corgi Squad', 'dir' => 'C:\Users\binar\Documents\websites\TheCorgiSquad'],
        'universe' => ['label' => 'Universe', 'dir' => 'C:\Users\binar\Documents\Universe'],
        'video' => ['label' => 'Video', 'dir' => 'C:\Users\binar\Documents\websites\Studio\generators\Video'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Claude model choices (for win.launch-claude)
    |--------------------------------------------------------------------------
    | The ONLY values accepted as the "model" argument of a launch. Validated in
    | Laravel (by `id`) AND re-mapped to an actual model string inside the
    | Windows launcher (claude-session.ps1) — the id is passed over the wire, the
    | model string never is. `id` must be a [A-Za-z0-9_-] slug. The 'default'
    | entry (empty model) launches with the account's default model (no --model).
    */
    'models' => [
        ['id' => 'default', 'label' => 'Default', 'model' => ''],
        ['id' => 'opus-4-8', 'label' => 'Opus 4.8', 'model' => 'claude-opus-4-8'],
        ['id' => 'sonnet-5', 'label' => 'Sonnet 5', 'model' => 'claude-sonnet-5'],
        ['id' => 'fable-5', 'label' => 'Fable 5', 'model' => 'claude-fable-5'],
    ],

    /*
    |--------------------------------------------------------------------------
    | PCs (for the *.ping actions and franklin.wake)
    |--------------------------------------------------------------------------
    | id must be a slug. mac enables wake; ip enables ping. win.wake still
    | reads its MAC from `windows.mac` above.
    */
    'devices' => [
        ['id' => 'windows-pc', 'label' => 'Gemini', 'mac' => '34:5A:60:BB:6F:81', 'ip' => '192.168.0.197'],
        ['id' => 'franklin', 'label' => 'Franklin (her PC)', 'mac' => env('CP_FRANKLIN_MAC', ''), 'ip' => '192.168.0.108'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Disabled actions
    |--------------------------------------------------------------------------
    | Action ids listed here render greyed-out and cannot be executed. Use this
    | to gate rollout (e.g. keep destructive/box actions off until provisioned).
    */
    'disabled' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CP_DISABLED_ACTIONS', ''))
    ))),

    /*
    |--------------------------------------------------------------------------
    | HUB map (its own static site)
    |--------------------------------------------------------------------------
    | The map of every project, service and idea lives at websites\HubSite
    | (mini-PC port 120). The nav "HUB" link and the old /hub route point
    | there: the tailnet address when the request came in over ts.net, the
    | LAN address otherwise.
    */
    'hub_url' => [
        'lan' => env('CP_HUB_URL_LAN', 'http://192.168.0.164:120/'),
        'tailnet' => env('CP_HUB_URL_TAILNET', 'https://minipc.jackal-hippocampus.ts.net:471/'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups card (Lifeboat)
    |--------------------------------------------------------------------------
    | Lifeboat writes box.json (the mini-PC's 03:30 backup run) and pc.json
    | (Gemini's daily pull) into status_dir; www-data needs to read both. A
    | relative path is relative to the app. Their times carry no zone and are
    | read as `timezone` (the box's and Gemini's own).
    */
    'backups' => [
        'status_dir' => env('CP_BACKUP_STATUS_DIR', '/home/gemini/backups/status'),
        'timezone' => env('CP_BACKUP_TIMEZONE', 'America/Chicago'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Seeded admin (the only login; registration is disabled)
    |--------------------------------------------------------------------------
    */
    'admin' => [
        'name' => env('CP_ADMIN_NAME', 'Admin'),
        'email' => env('CP_ADMIN_EMAIL', 'admin@controlpanel.local'),
        'password' => env('CP_ADMIN_PASSWORD', 'change-me-please'),
    ],
];
