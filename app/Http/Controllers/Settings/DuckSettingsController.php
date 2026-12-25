<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\BotBuiltin;
use App\Models\Duck;
use App\Models\DuckPond;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\Ducks\DuckPondGate;
use App\Services\Ducks\DuckProduct;
use App\Services\Ducks\DuckService;
use App\Services\Ducks\DuckSupport;
use App\Support\ProductNav;
use App\Support\ProductSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Duck'n Quack's settings, at /settings/integrations/ducks: Test mode, the
 * fake-duck options and auto-spawn. Like Chat Plinko's, the page only exists
 * for an account that has the product installed, and the integrations
 * overview lists it on the same condition. Everything here is also reachable
 * from chat (`!ol duck ...`); the page and the chat commands write the same
 * settings, so they never disagree.
 */
class DuckSettingsController extends Controller
{
    public function __construct(private readonly DuckService $ducks) {}

    public function show(Request $request): Response
    {
        $user = $request->user();
        $integration = $this->integration($user);
        $settings = $this->ducks->settings($user);
        $pond = DuckPond::where('user_id', $user->id)->first();
        $now = DuckService::now();
        $inPlay = Duck::where('user_id', $user->id)->get()->filter(fn (Duck $d) => $d->inPlayAt($now));

        // A duck command missing from the streamer's builtins means one of
        // their own commands already had the name at install time.
        $have = BotBuiltin::where('user_id', $user->id)->whereIn('command', ['duck', 'pop', 'quack'])->pluck('command')->all();

        return Inertia::render('settings/integrations/ducks', [
            'nav' => ProductNav::forSlug($user, DuckProduct::SLUG),
            // The links back to the install page and the designer.
            'back' => ProductSettings::backFor('settings.integrations.ducks.show'),
            'ducks' => [
                'enabled' => (bool) $integration->enabled,
                'test_mode' => (bool) $integration->test_mode,
                'spawn_pops' => $settings['spawn_pops'],
                'auto_default' => $settings['auto_default'],
                'auto' => $settings['auto'],
                'round' => $pond?->toPond(),
                'paused' => (bool) $pond?->paused,
                'ducks_in_play' => $inPlay->count(),
                'fakes_in_play' => $inPlay->where('is_fake', true)->count(),
                'commands_taken' => array_values(array_diff(['duck', 'pop', 'quack'], $have)),
                // An object even when empty: as JSON [] the page reads `.pop` off Array.prototype.
                'command_words' => (object) $settings['command_words'],
                'max_fakes' => DuckService::MAX_FAKES,
                'auto_interval_min' => DuckService::AUTO_INTERVAL_MIN,
                'spawn_pops_max' => DuckSupport::TIER3_STACK,
            ],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $user = $request->user();
        $this->integration($user);
        $data = $request->validate([
            'spawn_pops' => ['required', 'integer', 'min:0', 'max:'.DuckSupport::TIER3_STACK],
            'auto_count' => ['required', 'integer', 'min:1', 'max:'.DuckService::MAX_FAKES],
            'auto_interval' => ['required', 'integer', 'min:'.DuckService::AUTO_INTERVAL_MIN, 'max:3600'],
        ]);

        $this->ducks->saveSpawnOptions($user, $data['spawn_pops'], $data['auto_count'], $data['auto_interval']);

        return back()->with('success', 'Fake duck settings saved.');
    }

    /** The streamer's own words for the three commands (DuckService::setCommandWords). */
    public function saveCommands(Request $request): RedirectResponse
    {
        $this->integration($request->user());
        $data = $request->validate([
            'duck' => ['nullable', 'string', 'max:31'],
            'pop' => ['nullable', 'string', 'max:31'],
            'quack' => ['nullable', 'string', 'max:31'],
        ]);

        $this->ducks->setCommandWords($request->user(), $data);

        return back()->with('success', 'Command words saved.');
    }

    public function setTestMode(Request $request): RedirectResponse
    {
        $data = $request->validate(['test_mode' => ['required', 'boolean']]);
        $integration = $this->integration($request->user());
        $integration->update(['test_mode' => $data['test_mode']]);
        $this->ducks->evaluate($request->user());

        return back();
    }

    /** Auto-spawn on with the saved default, or off: the page's one switch for it. */
    public function setAuto(Request $request): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'boolean']]);
        $this->integration($request->user());
        $this->ducks->adminSpawn($request->user(), $data['on'] ? 'auto' : 'auto off');

        return back();
    }

    /** 404 unless the product is installed: a setting for a product you do not have is noise. */
    private function integration(User $user): ExternalIntegration
    {
        abort_unless(DuckProduct::installedFor($user), 404);

        return ExternalIntegration::firstOrCreate(
            ['user_id' => $user->id, 'service' => DuckPondGate::SERVICE],
            ['enabled' => true, 'settings' => []],
        );
    }
}
