<?php

/*
 *
 *   ____            _       _           _                _
 *  / ___|__ _ _ __ | |_ ___| |__   __ _| |    ___   __ _(_)_ __
 * | |   / _` | '_ \| __/ __| '_ \ / _` | |   / _ \ / _` | | '_ \
 * | |__| (_| | |_) | || (__| | | | (_| | |__| (_) | (_| | | | | |
 *  \____\__,_| .__/ \__\___|_| |_|\__,_|_____\___/ \__, |_|_| |_|
 *            |_|                                   |___/
 *
 * This program is free software: you can redistribute and/or modify
 * it under the terms of the CSSM Unlimited License v2.0.
 *
 * This license permits unlimited use, modification, and distribution
 * for any purpose while maintaining authorship attribution.
 *
 * The software is provided "as is" without warranty of any kind.
 *
 * @author Sergiy Chernega
 * @link https://chernega.eu.org/
 *
 *
 */

declare(strict_types=1);

namespace ChernegaSergiy\CaptchaLogin\steps;

use ChernegaSergiy\CaptchaLogin\Main;
use Luthfi\XAuth\steps\AuthenticationStep;
use pocketmine\player\Player;

class CaptchaLoginStep implements AuthenticationStep {

    private Main $plugin;

    public function __construct(Main $plugin) {
        $this->plugin = $plugin;
    }

    public function getId(): string {
        return 'captcha_login';
    }

    public function start(Player $player): void {
        // Start captcha process for the player
        $this->plugin->startCaptchaProcess($player);
    }

    public function complete(Player $player): void {
        // Clean up after captcha completion if necessary
        $this->plugin->getLogger()->debug("CaptchaLogin step completed for " . $player->getName());
        // Advance the XAuth flow
        $this->plugin->getXAuth()->getAuthenticationFlowManager()->completeStep($player, $this->getId());
    }

    public function skip(Player $player): void {
        // If captcha is skipped (e.g., by config or if player is already authenticated by another step)
        $this->plugin->getLogger()->debug("CaptchaLogin step skipped for " . $player->getName());
        // Advance the XAuth flow
        $this->plugin->getXAuth()->getAuthenticationFlowManager()->skipStep($player, $this->getId());
    }
}
