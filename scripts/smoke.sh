#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT_DIR}"

# Per-run random APP_KEY (CAPTCHA signing fails closed without one); loopback is the trusted proxy so tests can
# simulate forwarding headers.
TEST_APP_KEY="base64:$(openssl rand -base64 32)"
PHP_RUN="docker run --rm --network host -e APP_ENV=testing -e APP_KEY=${TEST_APP_KEY} -e TRUSTED_PROXIES=127.0.0.1 -v ${ROOT_DIR}:/app -w /app -u $(id -u):$(id -g) ${PHP_IMAGE:-awshortlink-php:local} php"

for test_file in \
  tests/01_rls_and_roles_smoke.php \
  tests/02_algorithms_and_resolver_smoke.php \
  tests/03_links_workflow_audit_smoke.php \
  tests/04_iam_rbac_abac_inspector_smoke.php \
  tests/05_qr_analytics_csv_ssrf_smoke.php \
  tests/06_http_api_ui_artifact_ops_smoke.php \
  tests/07_admin_session_login_smoke.php \
  tests/08_security_hardening_smoke.php \
  tests/09_client_telemetry_smoke.php \
  tests/10_link_ownership_scope_smoke.php \
  tests/11_admin_link_handlers_rbac_smoke.php \
  tests/12_edit_form_no_self_activation_smoke.php \
  tests/13_approve_sod_smoke.php \
  tests/14_abuse_reports_scope_smoke.php \
  tests/15_rls_link_creator_scope_smoke.php \
  tests/16_docs_route_access_smoke.php \
  tests/17_link_expiry_create_approve_smoke.php \
  tests/18_edit_form_expiry_smoke.php \
  tests/19_admin_full_scope_sod_smoke.php \
  tests/20_release_build_scripts_smoke.php \
  tests/21_webroot_guard_smoke.php \
  tests/22_dashboard_unit_expiry_smoke.php \
  tests/23_dashboard_health_real_data_smoke.php \
  tests/24_iam_unit_scope_smoke.php \
  tests/25_access_inspector_real_smoke.php \
  tests/26_audit_verify_chain_authz_smoke.php \
  tests/27_single_user_hosting_rls_smoke.php \
  tests/28_actor_header_fail_closed_smoke.php \
  tests/29_api_key_create_ui_smoke.php \
  tests/30_iam_self_only_role_smoke.php \
  tests/31_iam_sensitive_role_dual_control_smoke.php \
  tests/32_destinations_evaluate_authz_smoke.php \
  tests/33_api_key_list_revoke_ratelimit_smoke.php \
  tests/34_base_path_smoke.php
do
  ${PHP_RUN} "${test_file}"
done

echo "==> [ALL PHP SMOKE & SECURITY TESTS PASSED]"

