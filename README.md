# Magento 2 Cron Watchdog

Free Magento 2 module from M-Connect Media. It notices when Magento cron stops running, shows a notice in the admin and emails you once, then emails again when cron is back.

- Product page: [mconnectmedia.com/magento-2-cron-watchdog.html](https://www.mconnectmedia.com/magento-2-cron-watchdog.html)
- Background and how to fix a stopped cron: [Magento cron not running: how to find out and fix it](https://www.mconnectmedia.com/blog/magento-cron-not-running/)

## The problem

Magento runs a lot of store work from cron: order and invoice emails (when asynchronous sending is on), indexers in "Update by Schedule" mode, sitemaps, currency rates, catalog price rules and cleanup jobs. When the server crontab is lost after a migration, a PHP upgrade or a change of file owner, all of that stops without any error on the storefront or in the admin.

Nobody sees it until a customer asks why no order email arrived, or prices on the site stop matching the catalog. A cron job cannot report that cron is dead, so the check has to come from somewhere else.

## What this module does

- Reads the `cron_schedule` table with one aggregate query and works out:
  - the last time any cron job started or finished (`MAX(executed_at)` and `MAX(finished_at)`),
  - jobs stuck with status `running` for longer than a set number of minutes,
  - jobs still `pending` more than 30 minutes after their scheduled time,
  - jobs with status `error` or `missed` in the last 24 hours.
- Runs that check from normal storefront and admin page requests, at most once per check interval (15 minutes by default). It hooks into the `controller_front_send_response_before` event. On all other requests it does one config read and one cache read. The cache key is saved before the check starts, so parallel requests do not all run it.
- Adds `bin/magento mconnect:cron:check`. It prints the status and exits with code 1 when cron is unhealthy, so you can call it from a system cron job or a monitoring tool. It also updates the incident state and can send the email, like the web check. Add `--no-record` to only print the status.
- Shows an admin system message, to admins whose role may open the Cron Watchdog settings, while cron is unhealthy, for example "Magento cron has not run since 2026-12-06 08:15:00 UTC", with a link to the settings.
- Sends one email when cron goes from healthy to unhealthy and one email when it recovers. The incident state is kept in Magento's `flag` table, so you get one email per incident, not one every 15 minutes.
- Writes problems, recoveries, sent emails and any error from the check to `var/log/cron_watchdog.log`. An error in the check never breaks a page.

### Fresh installs and dev boxes

If `cron_schedule` is empty, cron has never run, and the module reports "No cron runs recorded". The admin notice and the CLI show this right away. The problem email waits until the module has been checking for one hour. On a local or staging copy where cron was never set up, you get the admin notice but no email in the first hour. Turn off email alerts on those copies if you do not want the email at all.

### When a rule counts as unhealthy

| Rule | Unhealthy when |
|---|---|
| Last run | No job started or finished for more than "Max Minutes Since Last Cron Run", or no job has ever run |
| Stuck jobs | At least one job has had status `running` for more than "Stuck Job Minutes" |
| Backlog | The number of jobs still `pending` 30 minutes after their scheduled time is equal to or above "Backlog Threshold" |
| Errors | "Treat Job Errors as Unhealthy" is Yes and at least one job ended as `error` or `missed` in the last 24 hours |

Set a number to 0 to turn that rule off. A store where no job has ever run is always reported as unhealthy. The error count is always printed by the CLI, even when the errors rule is off.

## What it does not do

- It does not restart cron or run jobs for you. It tells you that cron stopped. You still have to fix the crontab or the server.
- The web check only runs when someone visits the store or the admin. On a store with no traffic, use the CLI command from a system cron job or your monitoring tool.
- If cron stops while nobody visits the site, the email goes out on the first visit after the check interval has passed.
- It reads `cron_schedule` only. It does not look at queue consumers, the Adobe Commerce cloud scheduler or jobs outside Magento.
- The check request that does run sends the email inside that request. If your mail server is slow, that one request is slower.
- All times are shown in UTC, the way Magento stores them in `cron_schedule`.

## Settings

Stores > Configuration > M-Connect Media > Cron Watchdog. All settings are global (default scope).

| Setting | Config path | Default |
|---|---|---|
| Enabled | `mconnect_cron_watchdog/general/enabled` | Yes |
| Check Interval (minutes) | `mconnect_cron_watchdog/general/check_interval_minutes` | 15 |
| Max Minutes Since Last Cron Run | `mconnect_cron_watchdog/rules/max_minutes_since_last_run` | 30 |
| Stuck Job Minutes | `mconnect_cron_watchdog/rules/stuck_minutes` | 60 |
| Backlog Threshold | `mconnect_cron_watchdog/rules/backlog_threshold` | 100 |
| Treat Job Errors as Unhealthy | `mconnect_cron_watchdog/rules/alert_on_errors` | No |
| Email Alerts: Enabled | `mconnect_cron_watchdog/email/enabled` | Yes |
| Recipients | `mconnect_cron_watchdog/email/recipients` | empty (uses `trans_email/ident_general/email`) |
| Email Sender | `mconnect_cron_watchdog/email/sender` | General Contact |
| Problem Email Template | `mconnect_cron_watchdog/email/alert_template` | Cron Watchdog: Cron Problem |
| Recovery Email Template | `mconnect_cron_watchdog/email/recovery_template` | Cron Watchdog: Cron Recovered |
| Admin Notice: Enabled | `mconnect_cron_watchdog/notice/enabled` | Yes |

With "Enabled" set to No, the module does nothing on page requests, shows no notice and sends no email. The CLI command still prints the status but does not save state or send email.

## Requirements

| | |
|---|---|
| Magento | Open Source or Adobe Commerce 2.4.4 or later |
| Tested on | 2.4.8 and 2.4.9 |
| PHP | 7.4 or later (any version your Magento release supports) |
| Modules | `Magento_Cron`, `Magento_AdminNotification`, `Magento_Email`, `Magento_Store` |

<!-- mcm-screenshots:start -->
## Video guide

[![Cron Watchdog for Magento 2 video guide](docs/guide-poster.jpg)](docs/guide.mp4)

Click the image to watch the video guide (MP4).

## Screenshots

![Cron Watchdog for Magento 2: Warning in the admin when cron stops](docs/admin-notice.png)
*Warning in the admin when cron stops* While cron is down, every admin page carries this system message with the time of the last cron run and the pending backlog, so an admin whose role may open the module's settings sees the problem at sign-in.

![Cron Watchdog for Magento 2: The same check from the command line](docs/cron-check-cli.png)
*The same check from the command line* bin/magento mconnect:cron:check prints the cron status and exits with code 1 when cron is unhealthy, so an uptime monitor or a server script can raise the alarm too.

![Cron Watchdog for Magento 2: One email when cron stops](docs/alert-email.png)
*One email when cron stops* The first check that finds a problem sends one email listing what is wrong and when cron last ran. You do not get a new email on every check while the problem lasts.

![Cron Watchdog for Magento 2: One email when cron runs again](docs/recovery-email.png)
*One email when cron runs again* When cron starts running again you get a second email, with a reminder to check indexers and recent order emails that may have been delayed.

![Cron Watchdog for Magento 2: Settings](docs/settings.png)
*Settings* Set how often the check runs, how many minutes without a cron run counts as a problem, when a job counts as stuck, the backlog limit, and who gets the emails.

![Cron Watchdog for Magento 2, step by step](docs/flow.gif)

<!-- mcm-screenshots:end -->

## Install with Composer

```bash
composer config repositories.magento2-cron-watchdog vcs https://github.com/mcsventures/magento2-cron-watchdog
composer require mconnect/module-cron-watchdog:^1.0
bin/magento module:enable Mconnect_CronWatchdog
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:flush
```

## Install manually

Copy the repository contents to `app/code/Mconnect/CronWatchdog`, then run the same `bin/magento` commands as above.

## Check that it works

Run the check from the command line:

```bash
bin/magento mconnect:cron:check
echo $?
```

On a store where cron runs every minute, it prints `Status: HEALTHY` and the exit code is 0. To see the unhealthy case, stop cron (comment out the Magento lines in `crontab -l` for the Magento file owner), wait longer than "Max Minutes Since Last Cron Run" and run the command again. It prints `Status: UNHEALTHY`, the reason, and the exit code is 1.

To use it with a system cron job that runs outside Magento's own cron entry:

```bash
*/10 * * * * /usr/bin/php /var/www/magento/bin/magento mconnect:cron:check > /dev/null || echo "Magento cron is down" | mail -s "cron down" you@example.com
```

After a page request with cron stopped, open the admin. The system message bar shows "Magento cron has not run since ..." and `var/log/cron_watchdog.log` has a line starting with `Cron unhealthy`. To run the web check again before the interval ends, flush the cache with `bin/magento cache:flush` and load any page.

## Uninstall

```bash
bin/magento module:disable Mconnect_CronWatchdog
composer remove mconnect/module-cron-watchdog
bin/magento setup:upgrade
bin/magento cache:flush
```

The module stores its state in one row of the `flag` table (`flag_code = 'mconnect_cron_watchdog_state'`). You can delete that row after uninstalling.

## Need help with your store?

M-Connect Media builds and maintains Magento 2 stores. If cron, indexers or emails keep failing on your server, our team can find the cause and set up monitoring. See our [Magento support services](https://www.mconnectmedia.com/magento-support-services), our [Magento code audit](https://www.mconnectmedia.com/magento-code-audit), or [contact us](https://www.mconnectmedia.com/contact).

If one custom job keeps failing, our [Magento module development](https://www.mconnectmedia.com/magento-module-development) team can rewrite it.

## More free extensions from M-Connect Media

- Payflow Guard: [GitHub](https://github.com/mcsventures/magento2-payflow-guard), [product page](https://www.mconnectmedia.com/magento-2-payflow-guard.html)
- Store Health Check: [GitHub](https://github.com/mcsventures/magento2-store-health-check), [product page](https://www.mconnectmedia.com/magento-2-store-health-check.html)
- Spam Registration Blocker: [GitHub](https://github.com/mcsventures/magento2-spam-registration-blocker), [product page](https://www.mconnectmedia.com/magento-2-spam-registration-blocker.html)
- Admin Login Alert: [GitHub](https://github.com/mcsventures/magento2-admin-login-alert), [product page](https://www.mconnectmedia.com/magento-2-admin-login-alert.html)

- Security Headers: [GitHub](https://github.com/mcsventures/magento2-security-headers) | [Product page](https://www.mconnectmedia.com/magento-2-security-headers.html)

- Log and DB Cleaner: [GitHub](https://github.com/mcsventures/magento2-log-db-cleaner) | [Product page](https://www.mconnectmedia.com/magento-2-log-db-cleaner.html)

- Layered Navigation Noindex: [GitHub](https://github.com/mcsventures/magento2-layered-nav-noindex) | [Product page](https://www.mconnectmedia.com/magento-2-layered-nav-noindex.html)

- CMS Script Watch: [GitHub](https://github.com/mcsventures/magento2-cms-script-watch) | [Product page](https://www.mconnectmedia.com/magento-2-cms-script-watch.html)

- Admin Account Alert: [GitHub](https://github.com/mcsventures/magento2-admin-account-alert) | [Product page](https://www.mconnectmedia.com/magento-2-admin-account-alert.html)

- CSP Report Collector: [GitHub](https://github.com/mcsventures/magento2-csp-report-collector) | [Product page](https://www.mconnectmedia.com/magento-2-csp-report-collector.html)

- Failed Payment Log: [GitHub](https://github.com/mcsventures/magento2-failed-payment-log) | [Product page](https://www.mconnectmedia.com/magento-2-failed-payment-log.html)

- Pending Order Cancel: [GitHub](https://github.com/mcsventures/magento2-pending-order-cancel) | [Product page](https://www.mconnectmedia.com/magento-2-pending-order-cancel.html)

- Email Log: [GitHub](https://github.com/mcsventures/magento2-email-log) | [Product page](https://www.mconnectmedia.com/magento-2-email-log.html)

- CMS Revision History: [GitHub](https://github.com/mcsventures/magento2-cms-revision-history) | [Product page](https://www.mconnectmedia.com/magento-2-cms-revision-history.html)

- Low Stock Digest: [GitHub](https://github.com/mcsventures/magento2-low-stock-digest) | [Product page](https://www.mconnectmedia.com/magento-2-low-stock-digest.html)

- Guest Cart Guard: [GitHub](https://github.com/mcsventures/magento2-guest-cart-guard) | [Product page](https://www.mconnectmedia.com/magento-2-guest-cart-guard.html)

- Admin Action Log: [GitHub](https://github.com/mcsventures/magento2-admin-action-log) | [Product page](https://www.mconnectmedia.com/magento-2-admin-action-log.html)

- Admin Session Manager: [GitHub](https://github.com/mcsventures/magento2-admin-session-manager) | [Product page](https://www.mconnectmedia.com/magento-2-admin-session-manager.html)

- Category Mass Assign: [GitHub](https://github.com/mcsventures/magento2-category-mass-assign) | [Product page](https://www.mconnectmedia.com/magento-2-category-mass-assign.html)

- Order Fraud Hold: [GitHub](https://github.com/mcsventures/magento2-order-fraud-hold) | [Product page](https://www.mconnectmedia.com/magento-2-order-fraud-hold.html)

- Guest Coupon Limit: [GitHub](https://github.com/mcsventures/magento2-guest-coupon-limit) | [Product page](https://www.mconnectmedia.com/magento-2-guest-coupon-limit.html)

- Order Comment Author: [GitHub](https://github.com/mcsventures/magento2-order-comment-author) | [Product page](https://www.mconnectmedia.com/magento-2-order-comment-author.html)

- Group Minimum Order: [GitHub](https://github.com/mcsventures/magento2-group-minimum-order) | [Product page](https://www.mconnectmedia.com/magento-2-group-minimum-order.html)

- Salable Qty Fixer: [GitHub](https://github.com/mcsventures/magento2-salable-qty-fixer) | [Product page](https://www.mconnectmedia.com/magento-2-salable-qty-fixer.html)

- Promo Mass Actions: [GitHub](https://github.com/mcsventures/magento2-promo-mass-actions) | [Product page](https://www.mconnectmedia.com/magento-2-promo-mass-actions.html)

All our Magento 2 extensions: https://www.mconnectmedia.com/magento-2-extensions.html

## License

MIT. See [LICENSE](LICENSE). This module is free and comes without warranty. Report problems in [GitHub issues](https://github.com/mcsventures/magento2-cron-watchdog/issues).
