#!/usr/bin/env bash
# End-to-end check. Run after "docker compose up":  bash test.sh
BASE=${1:-http://localhost:8080}
RUN=$(date +%s)
A="alice$RUN@test.com"; B="bob$RUN@test.com"; fail=0

req() { # method path body token -> prints "body status"
  curl -s -w ' %{http_code}' -X "$1" "$BASE$2" -H 'Content-Type: application/json' \
       ${4:+-H "Authorization: Bearer $4"} ${3:+-d "$3"}
}
check() { # label expected-text actual
  if [[ "$3" == *"$2"* ]]; then echo "PASS  $1"; else echo "FAIL  $1 -> $3"; fail=1; fi
}
login() { req POST /api/users/login "{\"email\":\"$1\",\"password\":\"password123\"}" | sed -n 's/.*"token":"\([^"]*\)".*/\1/p' | sed 's#\\/#/#g'; }

check "register Alice" 201 "$(req POST /api/users/register "{\"name\":\"Alice\",\"email\":\"$A\",\"password\":\"password123\"}")"
check "register Bob"   201 "$(req POST /api/users/register "{\"name\":\"Bob\",\"email\":\"$B\",\"password\":\"password123\"}")"
check "duplicate email refused" 409 "$(req POST /api/users/register "{\"name\":\"A\",\"email\":\"$A\",\"password\":\"password123\"}")"
TA=$(login "$A"); TB=$(login "$B")
check "deposit 100"       200 "$(req POST /api/wallet/deposit '{"amount":"100"}' "$TA")"
check "send 30 to Bob"    200 "$(req POST /api/wallet/transfer "{\"to\":\"$B\",\"amount\":\"30\"}" "$TA")"
check "overdraft refused" 400 "$(req POST /api/wallet/transfer "{\"to\":\"$B\",\"amount\":\"500\"}" "$TA")"
check "Alice has 70"  '"70.00"' "$(req GET /api/wallet/balance '' "$TA")"
check "Bob has 30"    '"30.00"' "$(req GET /api/wallet/balance '' "$TB")"
check "Bob's history" 'Received from' "$(req GET /api/history '' "$TB")"
check "no token refused" 401 "$(req GET /api/wallet/balance)"
check "internal API hidden" 404 "$(req GET "/internal/users?email=$A")"
exit $fail
