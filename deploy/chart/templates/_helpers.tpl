{{/*
What the library chart vilna-service 0.8.0 does not have yet: credentials from Secrets, worker
Deployments, the migration Job and the CAs of Kafka and Valkey (S7.5 and S7.6 of bootstrap-infrastructure). When
the library has them, this file and the templates next to all.yaml go away (docs/deployment.md, "Chart").
*/}}
{{- define "php-service.v" -}}
{{- toYaml (index .Values "vilna-service") -}}
{{- end -}}

{{/* The names of a workload next to the web Rollout. Receives "root" and "role". */}}
{{- define "php-service.roleName" -}}
{{- printf "%s-%s" (index .root.Values "vilna-service").name .role -}}
{{- end -}}

{{/*
`name` differs from the one of the web pods: the Services and the Rollout select by it, and a worker
must never receive a request.
*/}}
{{- define "php-service.selectorLabels" -}}
app.kubernetes.io/name: {{ include "php-service.roleName" . | quote }}
app.kubernetes.io/instance: {{ .root.Release.Name | quote }}
{{- end -}}

{{- define "php-service.labels" -}}
{{ include "php-service.selectorLabels" . }}
app.kubernetes.io/component: {{ .role | quote }}
app.kubernetes.io/managed-by: {{ .root.Release.Service | quote }}
app.kubernetes.io/part-of: "vilnacrm"
{{- end -}}

{{- define "php-service.image" -}}
{{- $image := (index .root.Values "vilna-service").image -}}
{{- printf "%s@%s" $image.repository (required "vilna-service.image.digest is required" $image.digest) | quote -}}
{{- end -}}

{{- define "php-service.containerSecurityContext" -}}
allowPrivilegeEscalation: false
readOnlyRootFilesystem: true
runAsNonRoot: true
capabilities:
  drop:
    - ALL
{{- end -}}

{{/*
The address of the database. Kubernetes puts the two variables into the URL; the password of the role
must therefore have only letters and digits. Receives "root" and "host".
*/}}
{{- define "php-service.databaseEnv" -}}
{{- $db := .root.Values.database -}}
- name: DB_USER
  valueFrom:
    secretKeyRef:
      name: {{ $db.credentialsSecret | quote }}
      key: username
- name: DB_PASSWORD
  valueFrom:
    secretKeyRef:
      name: {{ $db.credentialsSecret | quote }}
      key: password
- name: DB_URL
  value: {{ printf "postgresql://$(DB_USER):$(DB_PASSWORD)@%s:%d/%s?sslmode=require" .host (int $db.port) $db.name | quote }}
{{- end -}}

{{/* What a log line says about its origin; the other pods have it from the ConfigMap. Receives "root". */}}
{{- define "php-service.originEnv" -}}
{{- $config := (index .root.Values "vilna-service").config -}}
- name: SERVICE_NAME
  value: {{ $config.SERVICE_NAME | quote }}
- name: SERVICE_ENV
  value: {{ $config.SERVICE_ENV | quote }}
{{- end -}}

{{/* The credentials of the web pods and the workers, one key at a time. Receives "root". */}}
{{- define "php-service.secretEnv" -}}
{{- $values := .root.Values -}}
{{ include "php-service.databaseEnv" (dict "root" .root "host" $values.database.host) }}
- name: APP_SECRET
  valueFrom:
    secretKeyRef:
      name: {{ $values.appSecret.secret | quote }}
      key: {{ $values.appSecret.key | quote }}
- name: KAFKA_SASL_PASSWORD
  valueFrom:
    secretKeyRef:
      name: {{ $values.kafka.credentialsSecret | quote }}
      key: {{ required "vilna-service.config.KAFKA_SASL_USERNAME is required" (index $values "vilna-service").config.KAFKA_SASL_USERNAME | quote }}
- name: KAFKA_CA_FILE
  value: /etc/kafka-ca/ca.crt
{{- with $values.cache.secret }}
{{- if not (has "valkey" (index $values "vilna-service").egress.classes) -}}
{{- fail "cache.secret needs the class `valkey` in vilna-service.egress.classes: without it no pod reaches Valkey" -}}
{{- end }}
- name: CACHE_DSN
  valueFrom:
    secretKeyRef:
      name: {{ . | quote }}
      key: {{ $values.cache.key | quote }}
- name: CACHE_CA_FILE
  value: /etc/valkey-ca/ca.crt
{{- end }}
{{- end -}}

{{/* The private authorities of Kafka and, with a cache, of Valkey. Both receive "root" and render a list. */}}
{{- define "php-service.caMounts" -}}
- name: kafka-ca
  mountPath: /etc/kafka-ca
  readOnly: true
{{- if .root.Values.cache.secret }}
- name: valkey-ca
  mountPath: /etc/valkey-ca
  readOnly: true
{{- end }}
{{- end -}}

{{- define "php-service.caVolumes" -}}
- name: kafka-ca
  configMap:
    name: {{ .root.Values.kafka.caConfigMap | quote }}
    defaultMode: 292 # 0444
    items:
      - key: ca.crt
        path: ca.crt
{{- if .root.Values.cache.secret }}
- name: valkey-ca
  configMap:
    name: {{ .root.Values.cache.caConfigMap | quote }}
    defaultMode: 292 # 0444
    items:
      - key: ca.crt
        path: ca.crt
{{- end }}
{{- end -}}

{{/* The fields that every pod of this chart shares. Receives "root". */}}
{{- define "php-service.podSpec" -}}
{{- with (index .root.Values "vilna-service").priorityClassName }}
priorityClassName: {{ . | quote }}
{{- end }}
automountServiceAccountToken: false
enableServiceLinks: false
securityContext:
  runAsNonRoot: true
  seccompProfile:
    type: RuntimeDefault
{{- end -}}

{{/*
Every object of the library. The web Rollout gets the credentials and the CAs, which the library
cannot express; nothing else of its output changes.
*/}}
{{- define "php-service.objects" -}}
{{- $ctx := dict "root" . -}}
{{- $docs := list -}}
{{- range $text := splitList "\n---\n" (include "vilna-service.all" .) -}}
{{- $doc := fromYaml $text -}}
{{- if $doc.Error -}}
{{- fail (printf "vilna-service rendered no YAML: %s" $doc.Error) -}}
{{- end -}}
{{- if eq $doc.kind "Rollout" -}}
{{- $pod := $doc.spec.template.spec -}}
{{- $web := first $pod.containers -}}
{{- $_ := set $web "env" (include "php-service.secretEnv" $ctx | fromYamlArray) -}}
{{- $_ := set $web "volumeMounts" (concat $web.volumeMounts (include "php-service.caMounts" $ctx | fromYamlArray)) -}}
{{- $_ := set $pod "volumes" (concat $pod.volumes (include "php-service.caVolumes" $ctx | fromYamlArray)) -}}
{{- $docs = append $docs (toYaml $doc) -}}
{{- else -}}
{{- $docs = append $docs $text -}}
{{- end -}}
{{- end -}}
{{- join "\n---\n" $docs -}}
{{- end -}}
