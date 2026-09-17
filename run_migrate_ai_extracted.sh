#!/bin/bash
cd /home/simpleai-dev/htdocs/dev.simpleai.co.il
cp .env.development .env
php spark migrate --all 2>&1
php spark migrate:status 2>&1
rm -f .env
