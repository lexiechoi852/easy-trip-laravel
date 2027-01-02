#!/usr/bin/env bash
# Deploys the API to Google Cloud Run with limits that keep the cost near zero.
#
#   scripts/deploy.sh setup    once: secrets, access, clean-up of old versions, budget email
#   scripts/deploy.sh link     once: make the secret that the website uses, and copy it
#   scripts/deploy.sh release  each time: build, migrate the database, start the new version, add approved places
#   scripts/deploy.sh seed     once, for a new database: add the starter attractions
#
# "setup" asks for the database password without showing it. "release" and "seed" read:
#   DB_HOST, DB_DATABASE, DB_USERNAME
set -euo pipefail

PROJECT=easy-trip-382816
REGION=northamerica-northeast2
SERVICE=easy-trip-api
SITE=https://easy-trip.lexiechoi.com
REPOSITORY="$REGION-docker.pkg.dev/$PROJECT/easy-trip-api"
RUNNER="$SERVICE@$PROJECT.iam.gserviceaccount.com"
MAX_COPIES=2
VERSIONS_KEPT=3
BUDGET=1

cd "$(dirname "$0")/.."
export CLOUDSDK_CORE_PROJECT=$PROJECT

confirm() {
    echo
    echo "$1"
    read -r -p "Continue? Type yes: " answer
    [ "$answer" = yes ] || { echo "Stopped. Nothing more was changed."; exit 1; }
}

save_secret() {
    if gcloud secrets describe "$1" >/dev/null 2>&1; then
        echo "Secret $1 already exists, so it was kept."
        cat >/dev/null
        return
    fi
    gcloud secrets create "$1" --replication-policy=automatic --data-file=-
}

allow_reading() {
    gcloud secrets add-iam-policy-binding "$1" \
        --member="serviceAccount:$RUNNER" \
        --role=roles/secretmanager.secretAccessor >/dev/null
}

setup() {
    confirm "This will, in project $PROJECT:
  1. turn on Secret Manager and the budget service
  2. create an account for the API that can read only its two secrets
  3. store a new app key and your database password as secrets
  4. delete stored API versions automatically, keeping the latest $VERSIONS_KEPT
  5. email you when monthly spending passes $BUDGET in your billing currency
     (this is an alert, it does not stop charges)"

    gcloud services enable secretmanager.googleapis.com billingbudgets.googleapis.com

    gcloud iam service-accounts describe "$RUNNER" >/dev/null 2>&1 ||
        gcloud iam service-accounts create "$SERVICE" --display-name="EasyTrip API"

    printf 'base64:%s' "$(openssl rand -base64 32)" | save_secret APP_KEY

    read -r -s -p "Database password (hidden): " password
    echo
    [ -n "$password" ] || { echo "No password given."; exit 1; }
    printf '%s' "$password" | save_secret DB_PASSWORD
    unset password

    allow_reading APP_KEY
    allow_reading DB_PASSWORD

    policy=$(mktemp)
    trap 'rm -f "$policy"' EXIT
    cat >"$policy" <<JSON
[
  {"name": "delete-old", "action": {"type": "Delete"}, "condition": {"olderThan": "1d"}},
  {"name": "keep-latest", "action": {"type": "Keep"}, "mostRecentVersions": {"keepCount": $VERSIONS_KEPT}}
]
JSON
    gcloud artifacts repositories set-cleanup-policies easy-trip-api \
        --location="$REGION" --policy="$policy" --no-dry-run

    billing=$(gcloud billing projects describe "$PROJECT" --format='value(billingAccountName.basename())')
    if gcloud billing budgets list --billing-account="$billing" --format='value(displayName)' | grep -qx EasyTrip; then
        echo "The EasyTrip budget already exists, so it was kept."
    else
        gcloud billing budgets create --billing-account="$billing" --display-name=EasyTrip \
            --budget-amount="$BUDGET" --filter-projects="projects/$PROJECT" \
            --threshold-rule=percent=0.5 --threshold-rule=percent=1.0
    fi

    echo "Setup is done. The API is not running yet."
}

link() {
    confirm "This will, in project $PROJECT:
  1. store a new random secret named WEBSITE_SECRET, or keep the one that exists
  2. let the API read it
  3. copy it to your clipboard, without showing it"

    openssl rand -hex 32 | tr -d '\n' | save_secret WEBSITE_SECRET
    allow_reading WEBSITE_SECRET
    gcloud secrets versions access latest --secret=WEBSITE_SECRET | pbcopy

    echo "Copied. In Vercel, add it as WEBSITE_SECRET for Production, marked as sensitive."
}

# Fills settings with what every copy of the API needs to start.
load_settings() {
    : "${DB_HOST:?Set DB_HOST first}" "${DB_DATABASE:?Set DB_DATABASE first}" "${DB_USERNAME:?Set DB_USERNAME first}"

    variables="APP_NAME=EasyTrip,APP_ENV=production,APP_DEBUG=false,LOG_CHANNEL=stderr"
    variables+=",CORS_ALLOWED_ORIGINS=$SITE"
    variables+=",DB_CONNECTION=pgsql,DB_SSLMODE=require,DB_PORT=5432"
    variables+=",DB_HOST=$DB_HOST,DB_DATABASE=$DB_DATABASE,DB_USERNAME=$DB_USERNAME"
    settings=(
        --region="$REGION"
        --service-account="$RUNNER"
        --set-env-vars="$variables"
        --set-secrets=APP_KEY=APP_KEY:latest,DB_PASSWORD=DB_PASSWORD:latest,WEBSITE_SECRET=WEBSITE_SECRET:latest
        --cpu=1
        --memory=512Mi
    )
}

# Runs one artisan command to the end and fails if it fails.
run_job() {
    gcloud run jobs deploy "$1" --image="$2" "${settings[@]}" \
        --command=php --args="$3" --max-retries=0 --execute-now --wait
}

release() {
    load_settings
    [ -z "$(git status --porcelain)" ] || { echo "Commit your changes first."; exit 1; }
    gcloud secrets describe WEBSITE_SECRET >/dev/null 2>&1 || { echo "Run scripts/deploy.sh link first."; exit 1; }
    image="$REPOSITORY/laravel:$(git rev-parse --short HEAD)"
    places=$(grep -c '"wikidata_id"' database/data/attractions.json 2>/dev/null || true)
    places=${places:-0}

    confirm "This will:
  1. build $image
  2. update the tables in $DB_DATABASE on $DB_HOST
  3. start the API for anyone on the internet, with no copies when idle and at most $MAX_COPIES
  4. add or update the $places approved places in database/data/attractions.json"

    gcloud builds submit --tag="$image" .
    run_job laravel-migrate "$image" artisan,migrate,--force
    gcloud run deploy "$SERVICE" --image="$image" "${settings[@]}" \
        --port=8080 --allow-unauthenticated --cpu-throttling \
        --min-instances=0 --max-instances="$MAX_COPIES"

    url=$(gcloud run services describe "$SERVICE" --region="$REGION" --format='value(status.url)')
    status=$(curl -s -o /dev/null -w '%{http_code}' -H 'Accept: application/json' "$url/api/attractions")
    [ "$status" = 401 ] || { echo "Expected the API to ask for a login (401) but got $status."; exit 1; }
    echo "The API is running at $url/api"

    # Last, so that the running version already credits the places it shows.
    run_job laravel-attractions "$image" artisan,attractions:load
}

seed() {
    load_settings
    image="$REPOSITORY/laravel:$(git rev-parse --short HEAD)"
    confirm "This will add the starter attractions to $DB_DATABASE on $DB_HOST.
It changes nothing if the database already has attractions."
    run_job laravel-seed "$image" artisan,db:seed,--force
}

case "${1:-}" in
    setup | link | release | seed) "$1" ;;
    *) sed -n '2,10p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
