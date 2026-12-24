# Member alerts

Deploy the application and migration together. Keep the existing root service worker at /pwa-worker.js on HTTPS. In-app updates work independently of push. The member bell is for unambiguous linked accounts.

## Web Push setup

From the private project root, use the same PHP binary as the app. Install the isolated Composer project before enabling delivery. Preserve the resulting tools/member-push/composer.lock for repeatable installs.

```sh
composer install --working-dir=tools/member-push --no-dev --prefer-dist --no-plugins --no-scripts
php artisan migrate --force
```

Generate one persistent VAPID pair per origin in a private shell. Do not copy keys to the repository or CI logs. Skip this step when keys already exist.

```sh
php -r 'require "tools/member-push/vendor/autoload.php"; $keys=Minishlink\WebPush\VAPID::createVapidKeys(); foreach (["publicKey"=>"WEBPUSH_PUBLIC_KEY","privateKey"=>"WEBPUSH_PRIVATE_KEY"] as $k=>$name) echo $name."=".$keys[$k].PHP_EOL;'
```

Save both variables in the server environment and set WEBPUSH_SUBJECT to the public HTTPS app origin or a monitored mailto address. Run php artisan config:cache. Verify php artisan schedule:list shows members:alerts every minute. Use one hosting cron entry for php artisan schedule:run each minute from the project root. An existing minute scheduler is enough. Do not start a second scheduler. The delivery command processes real due sends, so use staging for manual tests.

## Verification

1. Use a staging member on Android and an installed iPhone Home Screen web app. Open Home → bell → Settings → Enable push. Accept the system prompt. Test denial and disabling as well.
2. As owner, choose a branch and just the staging member, review both counts, then confirm. Close the app without logging out. Check the device and tap the push. Verify the full announcement, unread count, and mark-all. Provider acceptance does not confirm lock-screen display.
3. Check exclusion for another tenant, opted-out offers, settled bills and cancelled PT. Verify a future announcement in the gym time zone. Explicit logout removes the current session's registered device. Other devices remain active.
4. Monitor pending, accepted, invalid, skipped and failed jobs. Broadcasts fan out in pages of 100 per campaign per minute. Provider retries are bounded. No permanent queue daemon is required. Estimate delivery lag before large campaigns. Images use public storage, so never upload private information.
5. To pause push, unset WEBPUSH_PRIVATE_KEY and refresh the config cache. In-app reminders continue. Review queued deliveries before re-enabling.
