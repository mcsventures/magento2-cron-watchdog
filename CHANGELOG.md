# Changelog

## 1.0.1 (2026-12-18)
- The admin notice ID is now built with SHA-256 instead of md5(). No change in behavior.

## 1.0.0 (2026-12-06)
- First release.
- Cron health check that reads `cron_schedule` in one aggregate query: last run time, stuck "running" jobs, pending backlog, and error or missed jobs in the last 24 hours.
- Check runs from storefront and admin requests at most once per check interval (default 15 minutes), using a cache key as the throttle.
- `bin/magento mconnect:cron:check` prints the status and exits with 1 when cron is unhealthy. `--no-record` prints without saving state or sending email.
- Admin system message while cron is unhealthy.
- One problem email per incident and one recovery email, with recipients and sender identity in the settings. No problem email during the first hour after the module starts checking.
- Errors from the check are logged to `var/log/cron_watchdog.log` and never break a page.
