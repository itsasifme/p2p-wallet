#!/usr/bin/env bash
# Sets up p2p-wallet on your machine. Safe to run again.
# Usage: ./setup.sh
set -euo pipefail
cd "$(dirname "$0")"

need() {
  command -v "$1" >/dev/null 2>&1 || { echo "Missing $1. Install it, then run this again."; exit 1; }
}
step() { printf '\n==> %s\n' "$1"; }

need php
need composer
need npm

step "Installing PHP packages"
composer install

step "Installing front-end packages"
npm install
npm run build

if [ ! -f .env ]; then
  step "Creating .env"
  cp .env.example .env
  php artisan key:generate

  if ! grep -q "^DB_CONNECTION=sqlite" .env; then
    echo
    echo "Next: create a MySQL database and set the DB_* values in .env."
    echo "Also set the SMTP values and CURRENCY_API_KEY in .env."
    echo "Then run ./setup.sh again to set up the database."
    exit 0
  fi
fi

if grep -q "^DB_CONNECTION=sqlite" .env && [ ! -f database/database.sqlite ]; then
  touch database/database.sqlite
fi

step "Setting up the database"
# Seed only on the first run, so running this again adds no duplicate rows.
if php artisan migrate:status >/dev/null 2>&1; then
  php artisan migrate
else
  php artisan migrate --seed
fi

echo
echo "All set. Start the app with:"
echo "  php artisan serve"
echo "  php artisan queue:work   # in a second terminal"
echo "  npm run dev              # in a third terminal, for live reload"
