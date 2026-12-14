"""Check rendered Compose JSON from stdin. No daemon or live secrets needed."""
import json
import subprocess
import sys

config = json.load(sys.stdin)
services = config["services"]
assert set(services) == {"app", "nginx", "postgres", "risk-engine", "redis"}
for name, service in services.items():
    assert "container_name" not in service
    assert service["healthcheck"]["test"]
    assert service["mem_limit"]
    assert "privileged" not in service
    if name != "nginx":
        assert not service.get("ports")
    if name in {"postgres", "risk-engine", "redis"}:
        assert set(service["networks"]) == {"backend"}
assert config["networks"]["backend"]["internal"]
port, = services["nginx"]["ports"]
assert (port["host_ip"], str(port["published"]), port["target"]) == ("127.0.0.1", "443", 443)
env = services["app"]["environment"]
assert env["APP_ENV"] == "staging" and env["APP_DEBUG"] == "false"
assert env["ALERT_DEMO_ENABLED"] == sys.argv[1]
assert env["DB_USERNAME"] == "ocr_runtime" and env["SESSION_SECURE_COOKIE"] == "true"
assert not {"DB_PASSWORD", "APP_KEY", "REDIS_PASSWORD"} & env.keys()
assert {s["source"] for s in services["app"]["secrets"]} == {"app_key", "db_password", "redis_password"}
assert set(config["volumes"]) == {"pgdata"}
assert "PONG" in services["redis"]["healthcheck"]["test"][-1]
# The serializable Compose model re-escapes dollar signs for round trips.
for script in [services["redis"]["command"][0], services["redis"]["healthcheck"]["test"][-1]]:
    subprocess.run(["sh", "-n"], input=script.replace("$$", "$"), text=True, check=True)
print("Staging configuration passed for demo=" + sys.argv[1])
