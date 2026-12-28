# Local staging for phone tests

A second copy of Attendly on this computer, used to test the installed app on real phones. It is not on the internet and never touches the main `attendly_db`.

| | Main local copy | Staging |
|---|---|---|
| Address | http://127.0.0.1:8000 | https://(this computer):8443 |
| Files | project folder | `C:\Users\<you>\attendly-staging` |
| Database | `attendly_db`, port 3306 | `attendly_staging`, own server, port 3398, own password |
| People | real | invented (`StagingSeeder`) |
| Email | on | off, messages are discarded |

The copy is exported from Git, which holds no `.env`, uploads or database dumps. The seeder refuses to run unless `APP_ENV=staging` and the database has no employees.

## Set up
Run in Git Bash from the project folder, on a committed version with a current `npm run build`.

```bash
bash scripts/local-staging.sh create
bash scripts/local-staging.sh start        # this computer only
```

The accounts and their shared password are in `attendly-staging\accounts.txt`.

## Open it to phones on the same Wi-Fi
Use a trusted private network, never public Wi-Fi. No router change is needed; do not forward port 8443.

1. Find this computer's Wi-Fi address with `ipconfig`, for example 192.168.1.51.
2. In PowerShell as administrator, let devices on the same network reach the port:
   ```powershell
   New-NetFirewallRule -DisplayName "Attendly staging 8443" -Direction Inbound -Protocol TCP -LocalPort 8443 -RemoteAddress LocalSubnet -Profile Any -Action Allow
   ```
   Only devices on the same network can use this rule. If Windows has a Block rule for "Apache HTTP Server" on this network type, that rule wins and has to be changed first.
3. Restart staging on that address:
   ```bash
   bash scripts/local-staging.sh stop
   bash scripts/local-staging.sh cert 192.168.1.51
   bash scripts/local-staging.sh start 192.168.1.51
   ```
4. Send `attendly-staging\tls\ca.crt` to each phone (USB, AirDrop or a private message). It is a public certificate, not a secret.
   - **Android:** Settings, search "CA certificate", install the file. Android warns that the network may be monitored.
   - **iPhone:** open the file, then Settings > Profile Downloaded > Install. Then Settings > General > About > Certificate Trust Settings, and turn on "Attendly Staging Test CA".
5. Open the address in Chrome or Safari.

The certificate lasts 30 days and is limited to this computer's addresses. Its signing key is deleted when it is made. If the Wi-Fi address changes, repeat steps 3 and 4.

## Test an expired session
```bash
cd ~/attendly-staging/app && php artisan tinker --execute="DB::table('sessions')->delete();"
```
Then tap anything in the app. It must return to sign-in with a message.

## Roll back
`stop`, `remove`, then `create` from the wanted commit. For another commit, set `STAGING_REF` and rebuild the frontend from that commit first.

## Clean up
1. `bash scripts/local-staging.sh remove` stops the servers and deletes the folder.
2. As administrator: `Remove-NetFirewallRule -DisplayName "Attendly staging 8443"`
3. Remove Attendly and the test certificate from each phone. On iPhone: Settings > General > VPN & Device Management.

## Phone test sheet
Write PASS or FAIL and what you saw. Emulation does not count.

| Check | Android | iPhone |
|---|---|---|
| Device, system version, browser version | | |
| Install (Chrome: Install app. Safari: Share > Add to Home Screen) | | |
| Home-screen icon and name | | |
| Splash screen, opens without browser bars | | |
| Sign in, sign out | | |
| Nothing private after sign-out and Back | | |
| Dashboard | | |
| Attendance: change month, open a day | | |
| Leave: apply and cancel (asha) | | |
| Leave is refused until the profile is complete (ravi) | | |
| Payslip: open and download | | |
| Profile and documents | | |
| Notifications | | |
| Bottom bar, no sideways scrolling, nothing under the notch | | |
| Offline page in flight mode, recovers when back | | |
| Expired session returns to sign-in | | |
