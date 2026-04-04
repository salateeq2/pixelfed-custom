#!/bin/bash

echo "Starting Cloudflare Tunnel..."

TMPFILE=$(mktemp)

cloudflared tunnel --url http://localhost:8080 > $TMPFILE 2>&1 &
TUNNEL_PID=$!

echo "Waiting for tunnel URL..."

URL=""

while [ -z "$URL" ]; do
    URL=$(grep -o 'https://.*trycloudflare.com' $TMPFILE | head -n 1)
    sleep 1
done

echo "Tunnel URL: $URL"

DOMAIN=$(echo $URL | sed 's|https://||')

echo "Updating .env..."

sed -i "s|^APP_URL=.*|APP_URL=$URL|" .env
sed -i "s|^APP_DOMAIN=.*|APP_DOMAIN=$DOMAIN|" .env
sed -i "s|^SESSION_DOMAIN=.*|SESSION_DOMAIN=$DOMAIN|" .env

echo "Clearing Laravel config..."

docker exec pixelfed-app php artisan config:clear
docker exec pixelfed-app php artisan cache:clear
docker exec pixelfed-app php artisan optimize:clear

docker compose down
docker compose up -d


echo ""
echo "Tunnel running (PID $TUNNEL_PID)"
echo "Your Pixelfed is available at:"
echo "$URL"