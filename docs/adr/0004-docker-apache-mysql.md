# 0004 – Vývoj v Dockeru za Traefikem, Apache image a MySQL v compose

**Stav:** přijato

Vývojový server používá globální Traefik s certifikáty
a image PHP + Apache (dnes oficiální `php:8.6-apache` + `docker/php-setup.sh`), proto aplikace běží jako
PHP 8.6 + Apache na `https://fakturace.<vývojová doména>`. MySQL 8.4 je služba compose (vývojová
DB i testovací `fakturace_test_N` a `fakturace_e2e`).
