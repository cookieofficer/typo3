<?php

declare(strict_types=1);

namespace DataWolves\CookieOfficer\EventListener;

use DataWolves\CookieOfficer\Configuration\SettingsRepository;
use DataWolves\CookieOfficer\Service\Origin;
use DataWolves\CookieOfficer\Service\SnippetBuilder;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Event\PolicyMutatedEvent;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\HashValue;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Policy;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\SourceKeyword;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Zasady CSP frontendu, gdy witryna włączy Content-Security-Policy TYPO3 (domyślnie wyłączone).
 * Tylko dla witryny podłączonej do projektu: inne witryny instalacji zostają nietknięte.
 *
 * - script-src, connect-src, img-src: origin silnika (skrypt banera, declaration.js, zapis
 *   zgody, kraj gościa, obrazki banera),
 * - script-src: skróty SHA-256 naszych bloków inline. Działają także, gdy witryna wyłączy
 *   nonce (TYPO3 14: behavior.useNonce: false). Nonce z SnippetMiddleware zostaje: co.js
 *   przenosi go na swoje style i skrypty dopuszczone po zgodzie (applyNonce w co.ts),
 * - script-src-attr: 'unsafe-hashes' ze skrótem dokładnie jednego handlera onerror="__coRescue()"
 *   (nonce nie obejmuje atrybutów zdarzeń; inne handlery inline zostają zablokowane),
 * - style-src: nonce tylko wtedy, gdy witryna nie dopuszcza już stylów inline. Nonce obok
 *   'unsafe-inline' wyłączyłby 'unsafe-inline' i zablokował style inline samej witryny.
 * - skróty i script-src-attr tylko wtedy, gdy witryna nie dopuszcza skryptów inline (z tego
 *   samego powodu), a każdą zasadę tylko w dyrektywie, którą witryna już ogranicza.
 */
#[AsEventListener('cookieofficer/content-security-policy')]
final class ContentSecurityPolicyListener
{
    public function __construct(
        private readonly SettingsRepository $settingsRepository,
        private readonly LoggerInterface $logger,
    ) {}

    public function __invoke(PolicyMutatedEvent $event): void
    {
        // Błąd po naszej stronie nie może zepsuć nagłówka CSP witryny: wtedy nie dokładamy nic
        // (najwyżej nasz skrypt zostanie zablokowany, strona działa dalej).
        try {
            $this->mutate($event);
        } catch (\Throwable $e) {
            $this->logger->warning('CookieOfficer: CSP rules skipped', ['exception' => $e]);
        }
    }

    private function mutate(PolicyMutatedEvent $event): void
    {
        if (!$event->scope->isFrontendSite()) {
            return;
        }
        $site = $event->request?->getAttribute('site');
        if (!$site instanceof Site) {
            return;
        }
        $settings = $this->settingsRepository->get($site);
        if (!$settings->isConnected()) {
            return;
        }
        $policy = $event->getCurrentPolicy();
        $origin = new UriValue(Origin::get());
        // Dokładamy tylko do dyrektyw, które witryna już ogranicza (sama albo przez przodka,
        // np. default-src). Nowa dyrektywa bez źródeł witryny zablokowałaby jej obrazki, style
        // albo skrypty, które dziś są dozwolone bez ograniczeń.
        foreach ([Directive::ConnectSrc, Directive::ImgSrc] as $directive) {
            if (self::effective($policy, $directive) !== null) {
                $policy = $policy->extend($directive, $origin);
            }
        }
        $scripts = self::effective($policy, Directive::ScriptSrc);
        if ($scripts !== null) {
            $inlineAllowed = $policy->containsDirective($scripts, SourceKeyword::unsafeInline)
                && !$policy->containsDirective($scripts, SourceKeyword::strictDynamic);
            if ($inlineAllowed) {
                // Witryna dopuszcza skrypty inline: skrót albo nonce obok 'unsafe-inline' sprawiłby,
                // że przeglądarka zignoruje 'unsafe-inline' i zablokuje skrypty inline witryny.
                // Nasze bloki i onerror działają wtedy bez dodatków, wystarczy origin silnika.
                $policy = $policy->extend(Directive::ScriptSrc, $origin);
            } else {
                $hashes = [HashValue::hash("\n" . SnippetBuilder::inline('rescue.js', $settings->projectId) . "\n")];
                if ($settings->gcm) {
                    $hashes[] = HashValue::hash("\n" . SnippetBuilder::gcmDefault($settings->projectId, $settings->signals()) . "\n");
                }
                $policy = $policy
                    ->extend(Directive::ScriptSrc, $origin, ...$hashes)
                    ->extend(Directive::ScriptSrcAttr, SourceKeyword::unsafeHashes, HashValue::hash('__coRescue()'));
            }
        }
        $styles = self::effective($policy, Directive::StyleSrc);
        if ($styles !== null && !$policy->containsDirective($styles, SourceKeyword::unsafeInline)) {
            $policy = $policy->extend(Directive::StyleSrc, SourceKeyword::nonceProxy);
        }
        $event->setCurrentPolicy($policy);
    }

    /**
     * Dyrektywa, która naprawdę obowiązuje dla danego typu zasobu: ona sama albo najbliższy
     * przodek obecny w polityce (np. script-src-attr -> script-src -> default-src). Null, gdy
     * witryna tego typu zasobów nie ogranicza. API dostępne od TYPO3 13.4.0 (bez Policy::get()).
     */
    private static function effective(Policy $policy, Directive $directive): ?Directive
    {
        foreach ([$directive, ...$directive->getAncestors()] as $candidate) {
            if ($policy->has($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
