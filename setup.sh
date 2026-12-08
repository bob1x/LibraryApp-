#!/usr/bin/env bash
# Usage: ./setup.sh   (requires PHP 8.3+, Composer, Symfony-compatible extensions)
set -e
OVERLAY="$(cd "$(dirname "$0")" && pwd)"
composer create-project symfony/skeleton:"7.2.*" library
cd library
composer require webapp symfony/security-bundle symfony/http-client symfony/mailer --no-interaction
cp -r "$OVERLAY"/config "$OVERLAY"/src "$OVERLAY"/templates "$OVERLAY"/public .
cp "$OVERLAY"/env.local.example .env.local
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:schema:update --force
php bin/console app:seed
echo "Done. Edit .env.local (AI_API_KEY) then run: symfony serve   (or php -S localhost:8000 -t public)"
