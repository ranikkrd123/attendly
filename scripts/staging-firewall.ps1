# Windows Firewall rules for phone tests on the staging copy. See docs/staging.md.
#   on      (administrator) close XAMPP and port 5000 to the network, and open port 8443 to this Wi-Fi only
#   off     (administrator) remove these rules again
#   check   say whether the isolation is in place; exit code 0 means yes
# It only adds its own rules and never edits existing ones. In Windows a Block rule beats any Allow rule.
param([Parameter(Mandatory)][ValidateSet('on', 'off', 'check')][string]$Action, [string]$Address)
$ErrorActionPreference = 'Stop'
$group = 'Attendly staging'
$mainPorts = '80', '443', '3306', '5000', '8000'

function Get-Network([string]$ip) {
    $found = Get-NetIPAddress -AddressFamily IPv4 -IPAddress $ip -ErrorAction SilentlyContinue
    if (-not $found) { throw "$ip is not an address of this computer." }
    if ($found.PrefixLength -ne 24 -or $ip -notmatch '^(10|192\.168|172\.(1[6-9]|2\d|3[01]))\.') { throw "$ip is not on a private /24 network." }
    if (-not (Get-NetConnectionProfile -InterfaceIndex $found.InterfaceIndex -ErrorAction SilentlyContinue)) { throw "$ip is not on a connected network." }
    $p = [int[]]$ip.Split('.')
    $n = $p[0] * 16777216L + $p[1] * 65536L + $p[2] * 256L
    $text = { param([long]$v) '{0}.{1}.{2}.{3}' -f [math]::Floor($v / 16777216), ([math]::Floor($v / 65536) % 256), ([math]::Floor($v / 256) % 256), ($v % 256) }
    @{
        Inside  = "$(& $text $n)/255.255.255.0"
        Outside = "0.0.0.0-$(& $text ($n - 1))", "$(& $text ($n + 256))-255.255.255.255", '::/1', '8000::/1'
    }
}

function Test-Isolation([string]$ip) {
    $net = Get-Network $ip
    $problems = @()
    Get-NetFirewallProfile -PolicyStore ActiveStore | Where-Object { "$($_.Enabled)" -ne 'True' } | ForEach-Object { $problems += "Windows Firewall is off for $($_.Name) networks." }
    $rules = @(Get-NetFirewallRule -Group $group -ErrorAction SilentlyContinue | Where-Object { "$($_.Enabled)" -eq 'True' -and "$($_.Profile)" -eq 'Any' })
    $want = @(
        @{ Name = 'close XAMPP'; Action = 'Block'; Ports = $mainPorts; Remote = @('Any') }
        @{ Name = 'close 8443 to other networks'; Action = 'Block'; Ports = @('8443'); Remote = $net.Outside }
        @{ Name = 'open 8443 to this Wi-Fi'; Action = 'Allow'; Ports = @('8443'); Remote = @($net.Inside) }
    )
    foreach ($w in $want) {
        $rule = $rules | Where-Object { $_.DisplayName -eq "${group}: $($w.Name)" -and "$($_.Action)" -eq $w.Action -and "$($_.Direction)" -eq 'Inbound' }
        $ok = @($rule).Count -eq 1
        if ($ok) {
            $ports = @(($rule | Get-NetFirewallPortFilter).LocalPort) | Sort-Object
            $remote = @(($rule | Get-NetFirewallAddressFilter).RemoteAddress) -replace '/24$', '/255.255.255.0' | Sort-Object
            $ok = ($ports -join ',') -eq (@($w.Ports | Sort-Object) -join ',') -and ($remote -join ',') -eq (@($w.Remote | Sort-Object) -join ',')
        }
        if (-not $ok) { $problems += "Missing or changed firewall rule: $($w.Name)." }
    }
    $problems
}

if ($Action -ne 'check') {
    $me = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
    if (-not $me.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Run this in PowerShell as administrator.' }
}

if ($Action -eq 'off') {
    Get-NetFirewallRule -Group $group -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    'Removed. XAMPP follows the earlier firewall rules again.'
    exit 0
}

if (-not $Address) { throw 'Give the Wi-Fi address, for example -Address 192.168.1.51' }

if ($Action -eq 'on') {
    $net = Get-Network $Address
    Get-NetFirewallRule -Group $group -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    $common = @{ Group = $group; Direction = 'Inbound'; Protocol = 'TCP'; Profile = 'Any' }
    New-NetFirewallRule @common -DisplayName "${group}: close XAMPP" -Action Block -LocalPort $mainPorts | Out-Null
    New-NetFirewallRule @common -DisplayName "${group}: close 8443 to other networks" -Action Block -LocalPort 8443 -RemoteAddress $net.Outside | Out-Null
    New-NetFirewallRule @common -DisplayName "${group}: open 8443 to this Wi-Fi" -Action Allow -LocalPort 8443 -RemoteAddress $net.Inside | Out-Null
}

$problems = @(Test-Isolation $Address)
if ($problems.Count) { $problems; 'NOT ISOLATED'; exit 1 }
'ISOLATED: XAMPP is closed to the network, and 8443 is open to this Wi-Fi only.'
exit 0
