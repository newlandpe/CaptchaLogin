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

namespace Newlandpe\CaptchaLogin;

use Newlandpe\CaptchaLogin\captcha\CaptchaGenerator;
use Newlandpe\CaptchaLogin\steps\CaptchaLoginStep;
use czechpmdevs\imageonmap\FilledMapItemRegistry;
use czechpmdevs\imageonmap\ImageOnMap;
use czechpmdevs\imageonmap\item\FilledMap;
use Newlandpe\XAuth\Main as XAuthMain;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\Task;
use pocketmine\utils\TextFormat;

class Main extends PluginBase {

    /** @var array<string, array{code: string, mapId: int}> */
    public array $captchaData = [];

    /** @var array<string, \pocketmine\item\Item> */
    public array $heldItems = [];

    /** @var array<string, \pocketmine\scheduler\TaskHandler> */
    public array $captchaTimeoutTasks = [];

    /** @var array<string, int> */
    public array $captchaAttempts = [];

    private ?XAuthMain $xAuth = null;

    private string $captchaDir;

    private string $fontsDir;

    /** @var array<string, string> */
    private array $lastKnownIps = [];

    /** @var array<string, bool> */
    private array $playersRequiringCaptcha = [];

    public function onEnable(): void {
        if (!extension_loaded('gd')) {
            $this->getLogger()->error("This plugin requires the GD PHP extension! Please install php-gd.");
            $this->getServer()->getPluginManager()->disablePlugin($this);
            return;
        }

        $this->saveDefaultConfig();

        if ($this->getConfig()->get('use-freetype', true) && !function_exists('imagettftext')) {
            $this->getLogger()->error("Your GD extension was compiled without FreeType support. Please disable 'use-freetype' in config.yml or reinstall PHP with FreeType support.");
            $this->getServer()->getPluginManager()->disablePlugin($this);
            return;
        }

        $this->getServer()->getPluginManager()->registerEvents(new EventListener($this), $this);

        $xAuth = $this->getServer()->getPluginManager()->getPlugin("XAuth");
        if ($xAuth instanceof XAuthMain) {
            $this->xAuth = $xAuth;
            $api = $xAuth->getApi();
            if ($api !== null) {
                $this->getLogger()->info("Registering CaptchaLogin authentication step with XAuth.");
                $api->registerAuthenticationStep(new CaptchaLoginStep($this));
            } else {
                $this->getLogger()->warning("XAuth API not found. CaptchaLogin step will not be registered.");
            }
        }

        $this->captchaDir = $this->getDataFolder() . "captchas/";
        @mkdir($this->captchaDir, 0777, true);

        if ($this->getConfig()->get('use-freetype', true)) {
            $this->fontsDir = $this->getDataFolder() . "fonts/";
            @mkdir($this->fontsDir, 0777, true);

            $fontList = [
                "DINk.ttf",
                "AdventProRegular.ttf",
                "BorghsNormal.ttf",
                "CabinSketchRegular.ttf",
                "ShadowsIntoLight.ttf",
                "SourceCodePro.ttf",
                "BalooChettanRegular.ttf",
                "Chewy.ttf",
                "LoveYaLikeASisterRegular.ttf",
                "BalooBhaina.ttf"
            ];
            foreach ($fontList as $font) {
                if (!file_exists($this->fontsDir . $font)) {
                    $this->saveResource("fonts/" . $font);
                }
            }
        }

        // Load last known IPs on enable
        $this->loadLastKnownIps();
    }

    public function onDisable(): void {
        // Save last known IPs on disable
        $this->saveLastKnownIps();
    }

    public function getCaptchaDir(): string {
        return $this->captchaDir;
    }

    public function getFontsDir(): ?string {
        return $this->fontsDir ?? null;
    }

    public function getXAuth(): ?XAuthMain {
        return $this->xAuth;
    }

    public function setPlayerRequiresCaptcha(Player $player): void {
        $this->playersRequiringCaptcha[strtolower($player->getName())] = true;
    }

    public function startManualCaptchaProcess(Player $player): void {
        $api = $this->getXAuth()?->getApi();
        if ($api === null) {
            $this->getLogger()->error("Cannot start manual captcha process: XAuth API not available.");
            return;
        }

        // Pause XAuth's login kick timer while the player solves the captcha
        $api->cancelLoginTimeout($player);

        $name = $player->getName();
        $config = $this->getConfig();

        // Clear previous attempts and timeout task
        unset($this->captchaAttempts[$name]);
        if (isset($this->captchaTimeoutTasks[$name])) {
            $this->captchaTimeoutTasks[$name]->cancel();
            unset($this->captchaTimeoutTasks[$name]);
        }

        $captcha = new CaptchaGenerator(
            $this->getFontsDir() ?? '',
            (bool)$config->get('use-freetype'),
            (float)$config->get('captcha-scale', 1.0)
        );
        $code = $captcha->generateCode(
            (int)$config->get('captcha-length'),
            (string)$config->get('character-set')
        );
        $this->getLogger()->info("[CaptchaLogin DEBUG] Generated code for " . $player->getName() . ": " . $code);
        $file = $this->getCaptchaDir() . strtolower($name) . ".png";
        $captcha->draw($code, $file);

        try {
            $mapId = ImageOnMap::getInstance()->getImageFromFile($file, 1, 1, 0, 0);
            $mapItem = FilledMapItemRegistry::FILLED_MAP()->setMapId($mapId);

            $inventory = $player->getInventory();
            $heldIndex = $inventory->getHeldItemIndex();
            $originalItem = $inventory->getItem($heldIndex);

            $this->heldItems[$name] = $originalItem;
            $inventory->setItem($heldIndex, $mapItem);

            $this->captchaData[$name] = [
                'code' => $code,
                'mapId' => $mapId,
                'heldSlot' => $heldIndex,
                'is_manual' => true // Flag this as a manual captcha
            ];

            $player->sendMessage(TextFormat::GOLD . "Please enter the code from the map into the chat.");

            $timeoutSeconds = (int)$config->get("captcha-timeout-seconds", 60);
            if ($timeoutSeconds > 0) {
                $this->captchaTimeoutTasks[$name] = $this->getScheduler()->scheduleDelayedTask(new class($this, $player) extends Task {
                    private Main $plugin;
                    private Player $player;

                    public function __construct(Main $plugin, Player $player) {
                        $this->plugin = $plugin;
                        $this->player = $player;
                    }

                    public function onRun(): void {
                        $name = $this->player->getName();
                        if ($this->player->isOnline() && isset($this->plugin->captchaData[$name])) {
                            $this->player->kick("Captcha timeout. Please try again.");
                            if (isset($this->plugin->captchaData[$name])) {
                                $this->plugin->restorePlayerState($this->player);
                            }
                            unset($this->plugin->captchaData[$name]);
                            unset($this->plugin->heldItems[$name]);
                            unset($this->plugin->captchaAttempts[$name]);
                        }
                        unset($this->plugin->captchaTimeoutTasks[$name]);
                    }
                }, $timeoutSeconds * 20);
            }
        } catch (\Exception $e) {
            $this->getLogger()->logException($e);
            $player->kick("Failed to create the captcha map. Please notify an administrator.");
        }
    }

    public function startCaptchaProcess(Player $player): void {
        if (!$this->shouldShowCaptcha($player)) {
            XAuthMain::getInstance()?->getApi()?->skipAuthenticationStep($player, CaptchaLoginStep::STEP_ID);
            return;
        }

        $name = $player->getName();
        $config = $this->getConfig();

        // Remove player from the captcha requirement list
        unset($this->playersRequiringCaptcha[strtolower($name)]);

        // Clear previous attempts and timeout task
        unset($this->captchaAttempts[$name]);
        if (isset($this->captchaTimeoutTasks[$name])) {
            $this->captchaTimeoutTasks[$name]->cancel();
            unset($this->captchaTimeoutTasks[$name]);
        }

        $captcha = new CaptchaGenerator(
            $this->getFontsDir() ?? '',
            (bool)$config->get('use-freetype'),
            (float)$config->get('captcha-scale', 1.0)
        );
        $code = $captcha->generateCode(
            (int)$config->get('captcha-length'),
            (string)$config->get('character-set')
        );
        $this->getLogger()->info("[CaptchaLogin DEBUG] Generated code for " . $player->getName() . ": " . $code);
        $file = $this->getCaptchaDir() . strtolower($name) . ".png";
        $captcha->draw($code, $file);

        try {
            $mapId = ImageOnMap::getInstance()->getImageFromFile($file, 1, 1, 0, 0);
            $mapItem = FilledMapItemRegistry::FILLED_MAP()->setMapId($mapId);

            $inventory = $player->getInventory();
            $heldIndex = $inventory->getHeldItemIndex();
            $originalItem = $inventory->getItem($heldIndex);

            // Store the original item and set the map
            $this->heldItems[$name] = $originalItem;
            $inventory->setItem($heldIndex, $mapItem);

            $this->captchaData[$name] = [
                'code' => $code,
                'mapId' => $mapId,
                'heldSlot' => $heldIndex
            ];

            $player->sendMessage(TextFormat::GOLD . "Please enter the code from the map into the chat.");

            // Schedule captcha timeout task
            $timeoutSeconds = (int)$config->get("captcha-timeout-seconds", 60);
            if ($timeoutSeconds > 0) {
                $this->captchaTimeoutTasks[$name] = $this->getScheduler()->scheduleDelayedTask(new class($this, $player) extends Task {
                    private Main $plugin;
                    private Player $player;

                    public function __construct(Main $plugin, Player $player) {
                        $this->plugin = $plugin;
                        $this->player = $player;
                    }

                    public function onRun(): void {
                        $name = $this->player->getName();
                        if ($this->player->isOnline() && isset($this->plugin->captchaData[$name])) {
                            $action = (string)$this->plugin->getConfig()->get("captcha-failure-action", "kick");
                            $this->plugin->getLogger()->debug("Captcha timeout for " . $name . ". Action: " . $action);

                            if ($action === "regenerate_captcha") {
                                $isManual = (bool)($this->plugin->captchaData[$name]['is_manual'] ?? false);
                                $this->plugin->restorePlayerState($this->player);
                                if ($isManual) {
                                    $this->plugin->startManualCaptchaProcess($this->player);
                                } else {
                                    $this->plugin->startCaptchaProcess($this->player);
                                }
                                $this->player->sendMessage(TextFormat::RED . "Captcha timed out. New captcha generated.");
                                return;
                            }

                            if ($action === "kick") {
                                $this->player->kick("Captcha timeout. Please try again.");
                            }
                            // Clean up
                            if (isset($this->plugin->captchaData[$name])) {
                                $this->plugin->restorePlayerState($this->player);
                            }
                            unset($this->plugin->captchaData[$name]);
                            unset($this->plugin->heldItems[$name]);
                            unset($this->plugin->captchaAttempts[$name]);
                        }
                        unset($this->plugin->captchaTimeoutTasks[$name]);
                    }
                }, $timeoutSeconds * 20); // Convert seconds to ticks
            }
        } catch (\Exception $e) {
            $this->getLogger()->logException($e);
            $player->kick("Failed to create the captcha map. Please notify an administrator.");
        }
    }

    private function shouldShowCaptcha(Player $player): bool {
        $mode = (string)$this->getConfig()->get("captcha-display-mode", "always");
        $xAuth = $this->getXAuth();

        switch ($mode) {
            case "always":
                return true;

            case "unregistered_only":
                $api = $xAuth?->getApi();
                if ($api === null) {
                    $this->getLogger()->warning("XAuth API not found. 'unregistered_only' mode requires XAuth.");
                    return true; // Fallback to always show if XAuth is missing
                }
                return !$api->isRegistered($player->getName());

            case "on_failed_login":
                return isset($this->playersRequiringCaptcha[strtolower($player->getName())]);

            case "on_ip_change":
                $currentIp = $player->getNetworkSession()->getIp();
                $lastIp = $this->lastKnownIps[$player->getName()] ?? null;

                // Update last known IP for the player
                $this->lastKnownIps[$player->getName()] = $currentIp;

                if ($lastIp === null) {
                    // First time seeing this player's IP, don't show captcha
                    return false;
                }
                // Show captcha if IP has changed
                return $currentIp !== $lastIp;

            case "permission_based":
                return !$player->hasPermission("captchalogin.bypass");

            default:
                $this->getLogger()->warning("Unknown captcha-display-mode '{$mode}'. Falling back to 'always'.");
                return true;
        }
    }

    public function restorePlayerState(Player $player): void {
        $name = $player->getName();
        if(!isset($this->captchaData[$name])) {
            return;
        }

        $mapId = $this->captchaData[$name]['mapId'];
        $heldSlot = $this->captchaData[$name]['heldSlot'];
        $originalItem = $this->heldItems[$name] ?? VanillaItems::AIR();

        $inventory = $player->getInventory();
        $currentItem = $inventory->getItem($heldSlot);

        // Check if the map is still in the held slot before replacing
        if($currentItem instanceof FilledMap && $currentItem->getNamedTag()->getLong("map_uuid") === $mapId) {
            $inventory->setItem($heldSlot, $originalItem);
        } else { // If not, find it and replace it
            foreach ($inventory->getContents() as $slot => $item) {
                if($item instanceof FilledMap && $item->getNamedTag()->getLong("map_uuid") === $mapId) {
                    $inventory->setItem($slot, VanillaItems::AIR());
                    break;
                }
            }
            // Attempt to give the original item back
            if(!$inventory->canAddItem($originalItem)) {
                $player->getWorld()->dropItem($player->getPosition(), $originalItem);
            } else {
                $inventory->addItem($originalItem);
            }
        }

        unset($this->captchaData[$name]);
        unset($this->heldItems[$name]);
    }

    private function getLastKnownIpsFilePath(): string {
        return $this->getDataFolder() . "last_known_ips.json";
    }

    private function loadLastKnownIps(): void {
        $filePath = $this->getLastKnownIpsFilePath();
        if (file_exists($filePath)) {
            $content = file_get_contents($filePath);
            if ($content !== false) {
                $data = json_decode($content, true);
                if (is_array($data)) {
                    $this->lastKnownIps = $data;
                    $this->getLogger()->debug("Loaded last known IPs.");
                } else {
                    $this->getLogger()->warning("Failed to decode last known IPs data from " . $filePath);
                }
            }
        } else {
            $this->getLogger()->warning("Failed to read last known IPs file: " . $filePath);
        }
    }

    private function saveLastKnownIps(): void {
        $filePath = $this->getLastKnownIpsFilePath();
        $content = json_encode($this->lastKnownIps, JSON_PRETTY_PRINT);
        if ($content !== false) {
            if (file_put_contents($filePath, $content) === false) {
                $this->getLogger()->error("Failed to save last known IPs to " . $filePath);
            } else {
                $this->getLogger()->debug("Saved last known IPs.");
            }
        } else {
            $this->getLogger()->error("Failed to encode last known IPs data.");
        }
    }
}
