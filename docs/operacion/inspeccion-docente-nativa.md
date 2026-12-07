# Inspección docente en el anfitrión Linux

Esta modalidad ejecuta ClamAV y el clasificador en el anfitrión y mantiene los tres contenedores del MPW-V3 §1.3.4. También admite Laravel instalado de forma nativa. Las instrucciones corresponden a Ubuntu 24.04 con Python 3.12 y systemd. Ejecutar los comandos desde la raíz del proyecto.

## Preparar ClamAV y el modelo

Instalar los paquetes del sistema.

```bash
sudo apt-get install clamav-daemon clamav-freshclam python3.12-venv curl
```

Configurar una vez estas opciones en `/etc/clamav/clamd.conf`. El servicio local recibe los bytes por TCP en la interfaz de loopback.

```text
TCPSocket 3310
TCPAddr 127.0.0.1
AlertExceedsMax yes
```

En Ubuntu, activar también el puerto local en la unidad de socket de ClamAV. Mantener la entrada de socket Unix distribuida por el paquete.

```bash
sudo install -d /etc/systemd/system/clamav-daemon.socket.d
printf '[Socket]\nListenStream=127.0.0.1:3310\n' | sudo tee /etc/systemd/system/clamav-daemon.socket.d/inspection.conf >/dev/null
sudo systemctl daemon-reload
sudo systemctl enable --now clamav-freshclam clamav-daemon.socket clamav-daemon
sudo systemctl restart clamav-daemon.socket clamav-daemon
```

Instalar el mismo código y dependencias empleados por la imagen de inspección. El peso se obtiene y verifica **antes** de instalarlo.

```bash
set -e
sudo install -d /opt/acs-teacher-evidence /opt/model
sudo install -m 0644 docker/teacher-evidence/{scanner,renderer}.py /opt/acs-teacher-evidence/
sudo python3.12 -m venv /opt/acs-teacher-evidence/venv
sudo /opt/acs-teacher-evidence/venv/bin/pip install --only-binary=:all: -r docker/teacher-evidence/requirements.txt
model_file=$(mktemp)
trap 'rm -f "$model_file"' EXIT
model_url=$(awk '$1 == "ADD" && /model_quantized.onnx/ {print $3}' docker/teacher-evidence/Dockerfile)
model_sha=$(awk '$1 == "ADD" && /model_quantized.onnx/ {sub(/^--checksum=sha256:/, "", $2); print $2}' docker/teacher-evidence/Dockerfile)
curl --fail --location --proto '=https' "$model_url" --output "$model_file"
printf '%s  %s\n' "$model_sha" "$model_file" | sha256sum --check --status
sudo install -m 0444 "$model_file" /opt/model/model.onnx
```

## Conectar a Laravel

Con Sail en ejecución, obtener la dirección privada por la que `laravel.test` alcanza al anfitrión, y configurar el servicio para aceptar únicamente la subred compartida y el tráfico local. Para Laravel nativo en el mismo anfitrión, usar en su lugar `bind_ip=127.0.0.1` y `sail_subnet=127.0.0.1/32`.

```bash
bind_ip=$(docker compose exec -T laravel.test getent ahostsv4 host.docker.internal | awk 'NR == 1 {print $1}')
app_container=$(docker compose ps -q laravel.test)
sail_net=$(docker inspect -f '{{range $name, $_ := .NetworkSettings.Networks}}{{println $name}}{{end}}' "$app_container" | awk '/_sail$/ {print; exit}')
sail_subnet=$(docker network inspect -f '{{(index .IPAM.Config 0).Subnet}}' "$sail_net")
test -n "$bind_ip" && test -n "$sail_subnet"
```

Registrar el analizador como servicio de systemd. El proceso se ejecuta con un usuario dinámico y temporales privados. `IPAddressAllow` restringe el tráfico entrante y saliente a la red de Laravel y al antivirus local.

```bash
sudo tee /etc/systemd/system/acs-teacher-evidence.service >/dev/null <<EOF
[Unit]
Description=Inspección local de comprobantes docentes
After=network.target clamav-daemon.service
Wants=clamav-daemon.service

[Service]
WorkingDirectory=/opt/acs-teacher-evidence
ExecStart=/opt/acs-teacher-evidence/venv/bin/gunicorn --bind ${bind_ip}:18082 --workers 1 --threads 1 --timeout 55 --worker-tmp-dir /tmp scanner:application
Environment=CLAMD_HOST=127.0.0.1 CLAMD_PORT=3310 PYTHONDONTWRITEBYTECODE=1 OPENBLAS_NUM_THREADS=1
Environment=TEACHER_EVIDENCE_THREADS=4
DynamicUser=yes
PrivateTmp=yes
PrivateDevices=yes
ProtectHome=yes
ProtectSystem=strict
NoNewPrivileges=yes
CapabilityBoundingSet=
CPUQuota=400%
MemoryMax=1536M
TasksMax=96
IPAddressDeny=any
IPAddressAllow=localhost ${sail_subnet}
Restart=on-failure

[Install]
WantedBy=multi-user.target
EOF
sudo systemctl daemon-reload
sudo systemctl enable --now acs-teacher-evidence
```

En el `.env` de Laravel establecer `TEACHER_EVIDENCE_SCANNER_URL=http://host.docker.internal:18082` para Sail, o `http://127.0.0.1:18082` para PHP nativo. Verificar `/health` desde el mismo entorno de Laravel. La respuesta esperada es `{"ready":true}` cuando están disponibles los pesos y ClamAV.
