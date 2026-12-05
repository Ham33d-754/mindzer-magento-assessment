# Part 1 – Project Setup Report

## 1. Overview

The objective of Part 1 was to install Magento Open Source, integrate the Hyvä theme and the supplied custom modules, and create a child theme based on Hyvä.

The project was installed locally on Windows using WSL2 Ubuntu and Docker.

## 2. Problems Encountered and Resolutions

| Problem                                                                                                                     | Resolution                                                                                                                                  |
| --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------- |
| WSL2 initially failed because the Linux kernel components were missing and hardware virtualization was not enabled.         | Enabled the required virtualization components and installed/updated the WSL components.                                                    |
| Docker initially returned a permission-denied error when accessing `/var/run/docker.sock` without administrator privileges. | Adjusted the Docker access/configuration. Docker commands subsequently worked without `sudo`.                                               |
| Windows could not resolve the local `magento.test` domain.                                                                  | Added `127.0.0.1 magento.test` to the Windows hosts file.                                                                                   |
| The browser displayed a security warning when accessing the local HTTPS website.                                            | Identified this as a local development certificate trust warning. HTTPS remained available for local development.                           |
| Magento displayed a Media Gallery warning during setup/upgrade.                                                             | Reviewed the message. It concerned media files outside the permitted Media Gallery folders and did not prevent the upgrade from completing. |

## 3. Additional Troubleshooting Notes

- The Magento `theme:status` command was attempted but is not a valid Magento CLI command.
- An initial PHP ObjectManager verification command failed because the ObjectManager had not been initialized. This was a verification-command issue, not a confirmed Magento installation failure.
- The custom module names were initially entered directly into the Linux terminal. They are Magento module identifiers, not shell commands.
- Two-factor authentication modules were disabled in the local environment to simplify administrator access during development, as intended.

## 4. Final Setup Status

The following setup tasks were completed:

- Magento Open Source 2.4.9 installed successfully.
- Docker containers started and reached healthy status.
- Local storefront became accessible through `magento.test`.
- Hyvä Default Theme 1.5.5 installed.
- Custom Hyvä child theme created and selected.
- `Mindzer_EcoRating` module copied into Magento and enabled.
- `Mindzer_GiftMessagePlus` module copied into Magento and enabled.
- Magento upgrade and cache flushing completed successfully.

## 5. Conclusion

Part 1 was completed successfully. The local Magento environment, Hyvä theme, child theme, and supplied custom modules are installed.
