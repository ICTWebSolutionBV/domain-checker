<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Design variants of the mail-security page, fed by static fixtures. Local only
 * (see routes/web.php); nothing here touches DNS.
 */
class MailCheckDemoController extends Controller
{
    private const VARIANTS = [
        'a' => [
            'nl' => ['label' => 'Paspoort', 'description' => 'Het domein als paspoort: eindoordeel en protocolstrip bovenaan.'],
            'en' => ['label' => 'Passport', 'description' => 'The domain as a passport: verdict and protocol strip at the top.'],
        ],
        'b' => [
            'nl' => ['label' => 'Tegels', 'description' => 'Een tegel per protocol met nu en doel; klik voor de details.'],
            'en' => ['label' => 'Tiles', 'description' => 'One tile per protocol with now and target; click for the details.'],
        ],
        'c' => [
            'nl' => ['label' => 'Werkbank', 'description' => 'Voor het team: bevindingen links, details en records rechts.'],
            'en' => ['label' => 'Workbench', 'description' => 'For the team: findings on the left, details and records on the right.'],
        ],
        'd' => [
            'nl' => ['label' => 'Stappenplan', 'description' => 'Alles als stappenplan in de adviesvolgorde.'],
            'en' => ['label' => 'Roadmap', 'description' => 'Everything as a step-by-step plan in the order of the advice.'],
        ],
    ];

    private const SCENARIOS = [
        'rood' => ['nl' => 'Rood: kwetsbaar', 'en' => 'Red: vulnerable', 'domain' => 'kapsalon-voorbeeld.nl'],
        'oranje' => ['nl' => 'Oranje: aandacht', 'en' => 'Orange: attention', 'domain' => 'bouwbedrijf-voorbeeld.nl'],
        'groen' => ['nl' => 'Groen: goed', 'en' => 'Green: good', 'domain' => 'advocaat-voorbeeld.nl'],
        'parked' => ['nl' => 'Parked: geen mail', 'en' => 'Parked: no mail', 'domain' => 'oude-merknaam-voorbeeld.nl'],
    ];

    public function show(Request $request, ?string $variant = null): Response
    {
        $variant ??= 'a';
        $scenario = (string) $request->query('scenario', 'oranje');
        $view = $request->query('view') === 'rapport' ? 'rapport' : 'pagina';
        $lang = $request->query('lang') === 'en' ? 'en' : 'nl';

        abort_unless(isset(self::VARIANTS[$variant], self::SCENARIOS[$scenario]), 404);

        $fixture = json_decode(
            file_get_contents(resource_path('demo/mail-check/'.($lang === 'en' ? 'en/' : '')."{$scenario}.json")),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return Inertia::render('MailCheck/Demo/Variant'.strtoupper($variant), [
            'scan' => $fixture['scan'],
            'history' => $fixture['history'],
            'variant' => $variant,
            'scenario' => $scenario,
            'view' => $view,
            'lang' => $lang,
            'variants' => collect(self::VARIANTS)->map(fn ($v, $key) => ['key' => $key] + $v[$lang])->values(),
            'scenarios' => collect(self::SCENARIOS)
                ->map(fn ($s, $key) => ['key' => $key, 'label' => $s[$lang], 'domain' => $s['domain']])
                ->values(),
        ]);
    }
}
