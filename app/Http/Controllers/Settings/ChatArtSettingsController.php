<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ChatArtRound;
use App\Models\ExternalIntegration;
use App\Models\User;
use App\Services\ChatArt\ChatArtCatalogue;
use App\Services\ChatArt\ChatArtFormations;
use App\Services\ChatArt\ChatArtPalettes;
use App\Services\ChatArt\ChatArtProduct;
use App\Services\ChatArt\ChatArtService;
use App\Support\ProductNav;
use App\Support\ProductSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chat Makes Art's settings, at /settings/integrations/chat-makes-art: the
 * command word, the game rules, the palettes, the formations and Test mode.
 * The Duck'n Quack arrangement: not a registered integration (see
 * ChatArtProduct), the page 404s unless the product is installed, and the
 * integrations overview lists it on the same condition. Every rule is
 * enforced by ChatArtService; this controller only validates the shape of a
 * request and hands it over. A change applies from the next round: the one
 * chat is building keeps what it was shown.
 */
class ChatArtSettingsController extends Controller
{
    public function __construct(private readonly ChatArtService $art) {}

    public function show(Request $request): Response
    {
        $user = $request->user();
        $integration = $this->integration($user);
        $settings = $this->art->settings($user);
        $round = ChatArtRound::where('user_id', $user->id)->first();

        return Inertia::render('settings/integrations/chat-makes-art', [
            'art' => [
                'test_mode' => (bool) $integration->test_mode,
                'command' => $settings['command'],
                'max_stack' => $settings['max_stack'],
                'multi_shape' => $settings['multi_shape'],
                'max_per_chatter' => $settings['max_per_chatter'],
                'budget' => $settings['budget'],
                'idle_seconds' => $settings['idle_seconds'],
                'cooldown_seconds' => $settings['cooldown_seconds'],
                'announce' => ChatArtFormations::announces($settings),
                'palette_mode' => ChatArtPalettes::mode($settings),
                'palettes_enabled' => array_column(ChatArtPalettes::enabled($settings), 'id'),
                'fixed_palette' => $settings['fixed_palette'] ?? null,
                'palettes' => $this->art->palettesFor($user),
                'formations' => array_values(array_map(fn (array $f) => [
                    'id' => $f['id'],
                    'name' => $f['name'],
                    'rare' => $f['rarity'] === 'rare',
                    'odds' => $f['odds'] ?? null,
                ], array_filter(ChatArtCatalogue::formations(), fn (array $f) => in_array($f['rarity'], ['common', 'rare'], true)))),
                'formations_enabled' => array_column(ChatArtFormations::enabled($settings), 'id'),
                'round' => $round ? ['state' => $round->state, 'number' => $round->number, 'shapes' => count($round->shapes ?? [])] : null,
                'limits' => [
                    'max_stack' => ChatArtService::MAX_STACK_LIMIT,
                    'per_chatter_min' => ChatArtService::PER_CHATTER_MIN,
                    'budget_min' => ChatArtService::BUDGET_MIN,
                    'budget_max' => ChatArtService::BUDGET_MAX,
                    'idle_min' => ChatArtService::IDLE_MIN,
                    'idle_max' => ChatArtService::IDLE_MAX,
                    'cooldown_max' => ChatArtService::COOLDOWN_MAX,
                    'own_palettes' => ChatArtPalettes::OWN_MAX,
                    'colors_min' => ChatArtPalettes::COLORS_MIN,
                    'colors_max' => ChatArtPalettes::COLORS_MAX,
                ],
            ],
            'nav' => ProductNav::forSlug($user, ChatArtProduct::SLUG),
            // The buttons back to the install page and the designer.
            'back' => ProductSettings::backFor('settings.integrations.chat-art.show'),
        ]);
    }

    public function saveCommand(Request $request): RedirectResponse
    {
        $this->integration($request->user());
        $data = $request->validate(['command' => ['required', 'string', 'max:30']]);
        $this->art->setCommand($request->user(), $data['command']);

        return back()->with('success', 'Chat command saved.');
    }

    public function saveRules(Request $request): RedirectResponse
    {
        $this->integration($request->user());
        // Switched off, the number is left as it was stored and not judged.
        $multi = $request->boolean('multi_shape');
        $highest = (int) $request->input('max_stack') - 1;
        $range = $highest < ChatArtService::PER_CHATTER_MIN
            ? 'Set Shapes per round to '.(ChatArtService::PER_CHATTER_MIN + 1).' or more to allow more than one shape per viewer.'
            : 'Pick a number from '.ChatArtService::PER_CHATTER_MIN." to {$highest}, lower than Shapes per round.";
        $data = $request->validate([
            'max_stack' => ['required', 'integer', 'min:1', 'max:'.ChatArtService::MAX_STACK_LIMIT],
            'multi_shape' => ['sometimes', 'boolean'],
            'max_per_chatter' => $multi ? ['required', 'integer', 'min:'.ChatArtService::PER_CHATTER_MIN, 'lt:max_stack'] : ['exclude'],
            'budget' => ['required', 'integer', 'min:'.ChatArtService::BUDGET_MIN, 'max:'.ChatArtService::BUDGET_MAX],
            'idle_seconds' => ['required', 'integer', 'min:'.ChatArtService::IDLE_MIN, 'max:'.ChatArtService::IDLE_MAX],
            'cooldown_seconds' => ['required', 'integer', 'min:0', 'max:'.ChatArtService::COOLDOWN_MAX],
        ], [
            'max_per_chatter.required' => $range,
            'max_per_chatter.min' => $range,
            'max_per_chatter.lt' => $range,
        ]);
        if (array_key_exists('multi_shape', $data)) {
            $data['multi_shape'] = (bool) $data['multi_shape'];
        }
        $this->art->saveSettings($request->user(), $data);

        return back()->with('success', 'Rules saved.');
    }

    public function savePaletteChoice(Request $request): RedirectResponse
    {
        $this->integration($request->user());
        $data = $request->validate([
            'palette_mode' => ['required', 'string'],
            'palettes_enabled' => ['present', 'array'],
            'palettes_enabled.*' => ['string', 'max:40'],
            'fixed_palette' => ['nullable', 'string', 'max:40'],
        ]);
        $this->art->savePaletteChoice($request->user(), $data['palette_mode'], $data['palettes_enabled'], $data['fixed_palette'] ?? null);

        return back()->with('success', 'Palettes saved.');
    }

    public function storePalette(Request $request): RedirectResponse
    {
        return $this->writePalette($request, null);
    }

    public function updatePalette(Request $request, string $palette): RedirectResponse
    {
        return $this->writePalette($request, $palette);
    }

    public function destroyPalette(Request $request, string $palette): RedirectResponse
    {
        $this->integration($request->user());
        $this->art->deletePalette($request->user(), $palette);

        return back()->with('success', 'Palette deleted.');
    }

    public function saveFormations(Request $request): RedirectResponse
    {
        $this->integration($request->user());
        $data = $request->validate([
            'formations_enabled' => ['present', 'array'],
            'formations_enabled.*' => ['string', 'max:40'],
            'announce' => ['required', 'boolean'],
        ]);
        $this->art->saveFormations($request->user(), $data['formations_enabled']);
        $this->art->saveSettings($request->user(), ['announce' => (bool) $data['announce']]);

        return back()->with('success', 'Formations saved.');
    }

    public function setTestMode(Request $request): RedirectResponse
    {
        $data = $request->validate(['test_mode' => ['required', 'boolean']]);
        $integration = $this->integration($request->user());
        $integration->update(['test_mode' => $data['test_mode']]);
        // A stack waiting on a closed gate (D1) resumes at once, not at the next look.
        $this->art->evaluate($request->user());

        return back();
    }

    private function writePalette(Request $request, ?string $id): RedirectResponse
    {
        $this->integration($request->user());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.ChatArtPalettes::NAME_MAX],
            'colors' => ['required', 'array'],
            'colors.*' => ['string', 'max:7'],
        ]);
        // Its warnings come back with the page: palettesFor() works them out
        // for every palette, so they show beside it whenever it is listed.
        $this->art->savePalette($request->user(), $id, $data);

        return back()->with('success', "Palette {$data['name']} saved.");
    }

    /** 404 unless the product is installed: a setting for a product you do not have is noise. */
    private function integration(User $user): ExternalIntegration
    {
        abort_unless(ChatArtProduct::installedFor($user), 404);

        return ExternalIntegration::firstOrCreate(
            ['user_id' => $user->id, 'service' => ChatArtService::SERVICE],
            ['enabled' => true, 'settings' => ChatArtService::DEFAULTS],
        );
    }
}
