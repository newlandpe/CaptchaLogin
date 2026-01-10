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

namespace ChernegaSergiy\CaptchaLogin;

use Luthfi\XAuth\event\PlayerAuthenticationFailedEvent;
use Luthfi\XAuth\Main as XAuthMain;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerItemHeldEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\utils\TextFormat;

class EventListener implements Listener {

    private Main $main;

    public function __construct(Main $main) {
        $this->main = $main;
    }

    public function onChat(PlayerChatEvent $event): void {
        $player = $event->getPlayer();
        $name = $player->getName();

        if (!isset($this->main->captchaData[$name])) {
            return;
        }

        $event->cancel();
        $expected = $this->main->captchaData[$name]['code'];
        $msg = trim($event->getMessage());

        $caseSensitive = (bool)$this->main->getConfig()->get('case-sensitive-captcha', true); // Default to true (case-sensitive)

        $isCorrect = $caseSensitive ? (strcmp($msg, $expected) === 0) : (strcasecmp($msg, $expected) === 0);

        if ($isCorrect) {
            $isManual = $this->main->captchaData[$name]['is_manual'] ?? false;

            $player->sendMessage(TextFormat::GREEN . "Captcha passed!");
            $this->main->restorePlayerState($player);

            // Cancel timeout task
            if (isset($this->main->captchaTimeoutTasks[$name])) {
                $this->main->captchaTimeoutTasks[$name]->cancel();
                unset($this->main->captchaTimeoutTasks[$name]);
            }
            unset($this->main->captchaAttempts[$name]); // Clear attempts on success

            $xAuth = $this->main->getXAuth();
            if ($xAuth !== null) {
                if ($isManual) {
                    // This was a manual captcha, so we don't complete a step.
                    // Instead, we re-schedule the kick task and re-open the form.
                    if ((bool)$this->main->getConfig()->get('restart-xauth-kick-timer', true)) {
                        $xAuth->scheduleKickTask($player);
                    }

                    $formsEnabled = (bool)($xAuth->getConfig()->getNested("forms.enabled") ?? true);
                    if ($formsEnabled) {
                        $xAuth->getFormManager()->sendLoginForm($player);
                    } else {
                        $player->sendMessage((string)(((array)$xAuth->getCustomMessages()->get("messages"))["login_prompt"] ?? ""));
                    }
                } else {
                    // This was a captcha from the auth flow, so complete the step.
                    $xAuth->getAuthenticationFlowManager()->completeStep($player, "captcha_login");
                }
            }
        } else {
            $this->main->captchaAttempts[$name] = ($this->main->captchaAttempts[$name] ?? 0) + 1;
            $maxAttempts = (int)$this->main->getConfig()->get("captcha-max-attempts", 3);
            $failureAction = (string)$this->main->getConfig()->get("captcha-failure-action", "kick");

            if ($maxAttempts > 0 && $this->main->captchaAttempts[$name] >= $maxAttempts) {
                $this->main->getLogger()->debug("Max captcha attempts reached for " . $name . ". Action: " . $failureAction);
                if ($failureAction === "kick") {
                    $player->kick("Max captcha attempts reached. Please try again.");
                } elseif ($failureAction === "regenerate_captcha") {
                    $this->main->startCaptchaProcess($player);
                    $player->sendMessage(TextFormat::RED . "Max captcha attempts reached. New captcha generated.");
                }
                // Clean up
                if (isset($this->main->captchaData[$name])) {
                    $this->main->restorePlayerState($player);
                }
                unset($this->main->captchaData[$name]);
                unset($this->main->heldItems[$name]);
                unset($this->main->captchaAttempts[$name]);
                if (isset($this->main->captchaTimeoutTasks[$name])) {
                    unset($this->main->captchaTimeoutTasks[$name]);
                }
                if (isset($this->main->captchaAttempts[$name])) {
                    unset($this->main->captchaAttempts[$name]);
                }
            } else {
                $player->sendMessage(TextFormat::RED . "Incorrect, please try again. Attempts left: " . ($maxAttempts > 0 ? ($maxAttempts - $this->main->captchaAttempts[$name]) : "unlimited"));
            }
        }
    }

    public function onItemHeld(PlayerItemHeldEvent $event): void {
        $player = $event->getPlayer();
        if(isset($this->main->captchaData[$player->getName()])) {
            $event->cancel();
        }
    }

    public function onQuit(PlayerQuitEvent $event): void {
        $player = $event->getPlayer();
        $name = $player->getName();
        if(isset($this->main->captchaData[$name])) {
            $this->main->restorePlayerState($player);
        }
        // Also clean up any pending captcha data if player quits before completing
        if(isset($this->main->captchaData[$name])) {
            unset($this->main->captchaData[$name]);
        }
        if(isset($this->main->heldItems[$name])) {
            unset($this->main->heldItems[$name]);
        }
        if(isset($this->main->captchaTimeoutTasks[$name])) {
            unset($this->main->captchaTimeoutTasks[$name]);
        }
        if(isset($this->main->captchaAttempts[$name])) {
            unset($this->main->captchaAttempts[$name]);
        }
    }

    public function onPlayerAuthenticationFailed(PlayerAuthenticationFailedEvent $event): void {
        $player = $event->getPlayer();
        $config = $this->main->getConfig();

        if ($config->get("captcha-display-mode") !== "on_failed_login") {
            return;
        }

        $failedAttempts = $event->getFailedAttempts();
        $threshold = (int)$config->get("failed-login-attempts-threshold", 3);

        if ($failedAttempts >= $threshold) {
            if ($config->get('force-captcha-on-failure', true)) {
                $event->cancel();
                $this->main->startManualCaptchaProcess($player);
            } else {
                $this->main->setPlayerRequiresCaptcha($player);
                $player->sendMessage(TextFormat::YELLOW . "You have failed to login too many times. You will be required to solve a captcha on your next attempt.");
            }
        }
    }
}
