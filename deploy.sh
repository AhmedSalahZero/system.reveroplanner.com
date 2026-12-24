#!/bin/bash
set -e

# A step that fails stops the deploy here, and the site stays in maintenance mode.
trap 'echo ">>> DEPLOY FAILED. The site is still in maintenance mode."; echo ">>> Fix the error above and run ./deploy.sh again, or open the site with: /usr/local/bin/ea-php84 artisan up"' ERR

echo ">>> Maintenance mode ON"
/usr/local/bin/ea-php84 artisan down

echo ">>> Pulling latest code"
git status
git stash
git pull origin master

echo ">>> Installing dependencies"
/usr/local/bin/ea-php84 $(which composer) install --no-interaction --prefer-dist --optimize-autoloader

echo ">>> Clearing cache"
/usr/local/bin/ea-php84 artisan optimize:clear

echo ">>> Fixing permissions"
chmod -R 775 storage
chmod -R 775 bootstrap/cache

echo ">>> Running migrations"
/usr/local/bin/ea-php84 artisan migrate --force


echo ">>> Linking storage"
/usr/local/bin/ea-php84 artisan storage:link

echo ">>> Restarting queue workers"
/usr/local/bin/ea-php84 artisan queue:restart

echo ">>> Maintenance mode OFF"
/usr/local/bin/ea-php84 artisan up

echo ">>> Deployment finished successfully!"
