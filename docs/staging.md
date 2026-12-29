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
2. In PowerShell **as administrator**, from the project folder, let this Wi-Fi reach port 8443 and close everything else:
   ```powershell
   powershell -ExecutionPolicy Bypass -File scripts\staging-firewall.ps1 on -Address 192.168.1.51
   ```
   It must end with "READY". It adds five rules, then switches off the rule `DA-FW-Public-Stealth`, which blocks every incoming connection and would also stop the phones. `start` refuses a Wi-Fi address until this is in place. Do not run the Deutsche Antivirus project during the tests: it may change its own firewall rules.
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
6. On the phone, `http://192.168.1.51/`, `https://192.168.1.51/`, `http://192.168.1.51:5000/`, `http://192.168.1.51:8000/` and `http://192.168.1.51:47821/` must **not** open. If one does, stop staging and check the firewall.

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
2. As administrator: `powershell -ExecutionPolicy Bypass -File scripts\staging-firewall.ps1 off`. It switches the earlier rule on again, then removes ours. Do this before joining another network. It survives a restart, so do not forget it.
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

## GPS test sheet
Run every line four times: Android Chrome, Android installed app, iPhone Safari, iPhone installed app. Write PASS or FAIL, the time, and what you saw. Do not test beside a private address you would not want HR testers to see: staging stores the real position of the phone.

Write down first: phone model, system version (Android: Settings > About phone. iPhone: Settings > General > About), browser version (Chrome: Settings > About Chrome. Safari has the iOS version).

| # | Do this | Expected |
|---|---|---|
| 1 | Sign in, sign out, sign in | No punch and no location question |
| 2 | Tap Punch In and allow location | "You are punched in." |
| 3 | Move at least 50 m, tap Punch Out | "You are punched out." HR sees two different positions |
| 4 | Double-tap Punch In quickly | One session only |
| 5 | Signed in on a second device, tap Punch In there too | Refused: already punched in |
| 6 | Block location for the site, tap Punch In | Clear message, nothing recorded, "Send to HR" offered |
| 7 | Send to HR with a reason | Waits for HR; the day counts only after HR accepts |
| 8 | Turn off the phone's location service, tap Punch In | Clear message, nothing recorded |
| 9 | Outdoors with precise location | Accuracy below 200 m, no accuracy flag |
| 10 | Turn off precise location for the browser or app, punch | Accuracy above 200 m, flagged for HR, position kept |
| 11 | Flight mode with the page open | Punching is unavailable and says why; works again when back online |
| 12 | Turn on flight mode directly after tapping Punch Out, then go online and try again | Punch recorded once |
| 13 | Clear the sessions on this computer (see above), tap Punch In | Returns to sign-in, nothing recorded |
| 14 | As hr@staging.invalid open GPS attendance | Positions, accuracy and flags are right; accept and refuse work with a reason |
| 15 | As maya (manager) | Times visible, positions not |

Precise location: Android, Settings > Apps > Chrome > Permissions > Location > Use precise location. iPhone, Settings > Privacy & Security > Location Services > Safari Websites (or the browser used) > Precise Location.
