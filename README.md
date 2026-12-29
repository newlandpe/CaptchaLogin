<img src=".github/logo.png" align="right" width="128" alt="CaptchaLogin logo">

# CaptchaLogin

[![Build](https://github.com/newlandpe/CaptchaLogin/actions/workflows/build.yml/badge.svg)](https://github.com/newlandpe/CaptchaLogin/actions/workflows/build.yml)

A PocketMine-MP plugin that protects your server from bots by requiring players to solve a captcha shown on a map image during the login process. This plugin integrates with XAuth's authentication flow.

## Features

- **Image-Based Captcha:** Displays a captcha on a map in the player's hand, requiring them to enter the code in chat.
- **Customizable:** Control the captcha's length, character set, and appearance.
- **Flexible Display Modes:** Configure when the captcha should be shown:
  - `always`: For every player.
  - `unregistered_only`: Only for players who have not registered with XAuth yet.
  - `on_ip_change`: When a player's IP address changes.
  - `permission_based`: For everyone except players with a specific permission.
  - `on_failed_login`: After a configurable number of failed login attempts.
- **Intelligent Failed Login Handling:** When using the `on_failed_login` mode, the plugin can be configured to immediately force a captcha check, seamlessly integrating with the XAuth login process.

## Dependencies

This plugin requires the following on your server:

- **PHP `gd` extension** (required; plugin disables itself if missing). **FreeType support** (`imagettftext`) is also required when `use-freetype: true`.
- **[ImageOnMap](https://poggit.pmmp.io/p/ImageOnMap)**: Used to display the captcha image on a map.
- **[XAuth](https://github.com/newlandpe/xauth-pmmp)** (`xauth-pmmp` v2.0): Integrates with the centralized `xauthd` authentication flow via `XAuthAPI`.

### `xauthd.toml` Auth Flow Setup

`CaptchaLogin` registers the custom `captcha_login` step with `xauth-pmmp` v2.0. Add it to `register_chain` and/or `login_chain` in **`xauthd.toml`**:

```toml
[auth_flow]
register_chain = ["captcha_login", "register"]
login_chain = ["password", "captcha_login"]
```

Ensure `session.login-timeout` in `plugin_data/XAuth/config.yml` is at least as long as `captcha-timeout-seconds` in `plugin_data/CaptchaLogin/config.yml`.

## Permissions

| Permission | Description | Default |
| --- | --- | --- |
| `captchalogin.bypass` | Allows the player to bypass the captcha when `captcha-display-mode` is set to `permission_based`. | `op` |

## Configuration

The main configuration is located in `plugin_data/CaptchaLogin/config.yml`.

```yaml
# Whether to use FreeType for rendering fonts. Requires FreeType support in your GD extension.
use-freetype: true

# Scale factor for the captcha image. 1.0 is default.
captcha-scale: 1.0

# Length of the captcha code.
captcha-length: 5

# Character set to use for captcha generation.
character-set: "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789"

# Whether the captcha input is case-sensitive.
case-sensitive-captcha: true

# Timeout in seconds for solving the captcha. If 0, no timeout.
captcha-timeout-seconds: 60

# Maximum number of incorrect captcha attempts before an action is taken.
captcha-max-attempts: 3

# Action to take when captcha times out or max attempts are reached.
# Possible values: "kick", "regenerate_captcha"
captcha-failure-action: "kick"

# Determines when the captcha is shown to a player.
# Possible values: "always", "unregistered_only", "on_failed_login", "on_ip_change", "permission_based"
captcha-display-mode: "always"

# Number of failed login attempts before the captcha is displayed.
failed-login-attempts-threshold: 3

# If true, the captcha will be forced immediately after reaching the threshold.
# Pauses XAuth's login kick timer and re-opens the login prompt after the captcha is solved.
# If false, the player will be prompted on their next login attempt.
force-captcha-on-failure: true

# If true, the XAuth kick timer will be restarted after a successful manual captcha.
# This is only active when force-captcha-on-failure is true.
restart-xauth-kick-timer: true
```

## How It Works

1. When a captcha is required (based on your `config.yml`), the player will see a map in their hand with a randomly generated code.
2. The player must type this code into the chat.
3. If the code is correct, the authentication process continues.
4. If the code is incorrect, they can try again until they reach the maximum number of attempts.

## Contributing

Contributions are welcome and appreciated! Here's how you can contribute:

1. Fork the project
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

Please make sure to update tests as appropriate and adhere to the existing coding style.

## License

This project is licensed under the CSSM Unlimited License v2.0 (CSSM-ULv2). Please note that this is a custom license. See the [LICENSE](LICENSE) file for details.
