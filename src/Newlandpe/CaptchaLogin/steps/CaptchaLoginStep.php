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

namespace Newlandpe\CaptchaLogin\steps;

use Newlandpe\CaptchaLogin\Main;
use Newlandpe\XAuth\Application\Auth\Pipeline\Steps\AuthenticationStep;
use Newlandpe\XAuth\Main as XAuthMain;
use pocketmine\player\Player;

class CaptchaLoginStep implements AuthenticationStep {

    public const STEP_ID = 'captcha_login';

    private Main $plugin;

    public function __construct(Main $plugin) {
        $this->plugin = $plugin;
    }

    public function getId(): string {
        return self::STEP_ID;
    }

    public function start(Player $player): void {
        $this->plugin->startCaptchaProcess($player);
    }

    public function complete(Player $player): void {
        $this->plugin->getLogger()->debug("CaptchaLogin step completed for " . $player->getName());
        XAuthMain::getInstance()?->getApi()?->completeAuthenticationStep($player, $this->getId());
    }

    public function skip(Player $player): void {
        $this->plugin->getLogger()->debug("CaptchaLogin step skipped for " . $player->getName());
        XAuthMain::getInstance()?->getApi()?->skipAuthenticationStep($player, $this->getId());
    }
}
