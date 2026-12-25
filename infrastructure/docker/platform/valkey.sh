#!/bin/sh
# Starts Valkey or its Sentinel the way the platform does (`platform/addons/valkey` of
# bootstrap-infrastructure 902): only TLS, no default user, and the service reaches only its own keys.
set -eu

role="$1"
file="/tmp/$role.conf"
hash="$(tr -d '\n' < /platform/password | sha256sum | cut -d ' ' -f 1)"

tls() {
    echo "port 0"
    echo "tls-port $1"
    echo "tls-cert-file /platform/tls.crt"
    echo "tls-key-file /platform/tls.key"
    echo "tls-ca-cert-file /platform/ca.crt"
    echo "tls-auth-clients no"
    echo "tls-replication yes"
    echo "protected-mode no"
    echo "user default off"
    echo "user platform on #$hash ~* &* +@all"
}

if [ "$role" = valkey ]; then
    {
        tls 6379
        echo "databases 1"
        echo "maxmemory 100mb"
        echo "maxmemory-policy noeviction"
        echo 'save ""'
        # The rules of a service, copied from there.
        echo "user php-service-template on #$hash resetchannels ~$CACHE_PREFIX:* -@all +@read +@write +hello" \
            "+auth +ping +echo +quit +reset +select +command +client|id +client|getname +client|setname" \
            "+client|setinfo +client|reply +client|no-touch +@transaction +@scripting -@admin -@dangerous" \
            "-scan -randomkey -dbsize -function -script|flush -script|kill +info"
    } > "$file"
    exec valkey-server "$file"
fi

{
    tls 26379
    echo "dir /tmp"
    echo "user php-service-template on #$hash resetkeys resetchannels &+switch-master -@all +hello +auth" \
        "+ping +client|setname +client|setinfo +subscribe +unsubscribe +role" \
        "+sentinel|get-master-addr-by-name +sentinel|get-primary-addr-by-name +sentinel|sentinels" \
        "+sentinel|replicas +sentinel|slaves +sentinel|master +sentinel|masters +sentinel|primary" \
        "+sentinel|primaries"
    echo "sentinel resolve-hostnames yes"
    echo "sentinel announce-hostnames yes"
    echo "sentinel monitor valkey platform-valkey 6379 1"
    echo "sentinel auth-user valkey platform"
    echo "sentinel auth-pass valkey $(cat /platform/password)"
} > "$file"
exec valkey-sentinel "$file"
