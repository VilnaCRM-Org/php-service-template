#!/bin/bash
# Makes the authority, the certificate and the password of the local copies of the platform's Kafka and
# Valkey (`make platform-tests`). They are new for each volume, and nothing else uses them.
set -euo pipefail

cd /platform
[[ ! -f ready ]] || exit 0

openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -subj '/CN=local platform' -keyout ca.key -out ca.crt
# Another authority, for the tests that a client refuses it.
openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -subj '/CN=stranger' -keyout stranger.key -out stranger.crt
openssl req -newkey rsa:2048 -nodes -subj '/CN=platform' -keyout tls.key -out tls.csr
openssl x509 -req -in tls.csr -CA ca.crt -CAkey ca.key -CAcreateserial -days 3650 -out tls.crt \
    -extfile <(echo 'subjectAltName=DNS:platform-kafka,DNS:platform-valkey,DNS:platform-sentinel')
rm ca.key stranger.key tls.csr
openssl rand -hex 16 > password
chmod a+r ./*
touch ready
