# Windows Firewall for phone tests on the staging copy. See docs/staging.md.
#   on      (administrator) let this Wi-Fi reach port 8443, and close everything else on this computer
#   off     (administrator) put the firewall back as it was
#   check   say whether that is in place; exit code 0 means yes
#
# In Windows a Block rule beats any Allow rule, so the Block rule that normally closes this
# computer has to be switched off for the tests. "on" first adds Block rules that take over its
# work and switches it off last. "off" switches it on again first. It is never edited or deleted.
param([Parameter(Mandatory)][ValidateSet('on', 'off', 'check')][string]$Action, [string]$Address)
$ErrorActionPreference = 'Stop'
$group = 'Attendly staging'
$replaced = 'DA-FW-Public-Stealth'
$port = '8443'
$mark = 'Switched off for the tests: '

function Get-Network([string]$ip) {
    $found = Get-NetIPAddress -AddressFamily IPv4 -IPAddress $ip -ErrorAction SilentlyContinue
    if (-not $found) { throw "$ip is not an address of this computer." }
    if ($found.PrefixLength -ne 24 -or $ip -notmatch '^(10|192\.168|172\.(1[6-9]|2\d|3[01]))\.') { throw "$ip is not on a private /24 network." }
    $network = Get-NetConnectionProfile -InterfaceIndex $found.InterfaceIndex -ErrorAction SilentlyContinue
    if (-not $network) { throw "$ip is not on a connected network." }
    $p = [int[]]$ip.Split('.')
    $n = $p[0] * 16777216L + $p[1] * 65536L + $p[2] * 256L
    $text = { param([long]$v) '{0}.{1}.{2}.{3}' -f [math]::Floor($v / 16777216), ([math]::Floor($v / 65536) % 256), ([math]::Floor($v / 256) % 256), ($v % 256) }
    @{
        Type    = "$($network.NetworkCategory)" -replace 'Authenticated'
        Inside  = "$(& $text $n)/255.255.255.0"
        Outside = "0.0.0.0-$(& $text ($n - 1))", "$(& $text ($n + 256))-255.255.255.255", '::/1', '8000::/1'
    }
}

# Block rules come first, so an interrupted run leaves more closed, not more open.
function Get-Plan([hashtable]$net) {
    @{ Name = 'close to other networks'; Action = 'Block'; Protocol = 'Any'; Ports = @('Any'); Remote = $net.Outside }
    @{ Name = 'close all TCP ports except 8443'; Action = 'Block'; Protocol = 'TCP'; Ports = @('0-8442', '8444-65535'); Remote = @('Any') }
    @{ Name = 'close UDP'; Action = 'Block'; Protocol = 'UDP'; Ports = @('Any'); Remote = @('Any') }
    @{ Name = 'close ping'; Action = 'Block'; Protocol = 'ICMPv4'; Ports = @('Any'); Remote = @('Any') }
    @{ Name = 'open 8443 to this Wi-Fi'; Action = 'Allow'; Protocol = 'TCP'; Ports = @($port); Remote = @($net.Inside) }
}

function Get-Ours { @(Get-NetFirewallRule -Group $group -ErrorAction SilentlyContinue) }

# Windows' commands act on every rule when no name is given, so a missing name must stop the script.
function Get-Name($rule) {
    if ("$($rule.Name)" -notmatch '^[\w{}-]{8,}$') { throw 'A firewall rule without a usable name was found. Stopped.' }
    "$($rule.Name)"
}

# Other active rules on this type of network that would keep phones away from port 8443.
function Get-Blockers([hashtable]$net) {
    @(Get-NetFirewallRule -Direction Inbound -Action Block -Enabled True -ErrorAction SilentlyContinue | Where-Object {
        $_.Group -ne $group -and
        "$($_.Profile)" -match "\b(Any|$($net.Type))\b" -and
        "$(($_ | Get-NetFirewallApplicationFilter).Program)" -match '^(Any|.*\\httpd\.exe)$' -and
        "$(($_ | Get-NetFirewallPortFilter).Protocol)" -match '^(Any|TCP|6)$' -and
        (Test-Port @(($_ | Get-NetFirewallPortFilter).LocalPort))
    })
}

function Test-Port([string[]]$ports) {
    foreach ($p in $ports) {
        if ($p -eq 'Any' -or $p -eq $port) { return $true }
        if ($p -match '^(\d+)-(\d+)$' -and [int]$Matches[1] -le [int]$port -and [int]$port -le [int]$Matches[2]) { return $true }
    }
    $false
}

function Get-RuleProblems([hashtable]$net, [string]$onlyAction = '*') {
    $ours = Get-Ours
    foreach ($want in (Get-Plan $net | Where-Object { $_.Action -like $onlyAction })) {
        $rule = @($ours | Where-Object { $_.DisplayName -eq "${group}: $($want.Name)" })
        $ok = $rule.Count -eq 1 -and "$($rule[0].Enabled)" -eq 'True' -and "$($rule[0].Profile)" -eq 'Any' -and "$($rule[0].Direction)" -eq 'Inbound' -and "$($rule[0].Action)" -eq $want.Action
        if ($ok) {
            $filter = $rule[0] | Get-NetFirewallPortFilter
            $remote = @(($rule[0] | Get-NetFirewallAddressFilter).RemoteAddress) -replace '/24$', '/255.255.255.0'
            $ok = "$($filter.Protocol)" -eq $want.Protocol -and
                "$(($rule[0] | Get-NetFirewallApplicationFilter).Program)" -eq 'Any' -and
                ($want.Protocol -eq 'ICMPv4' -or ((@($filter.LocalPort) | Sort-Object) -join ',') -eq ((@($want.Ports) | Sort-Object) -join ',')) -and
                "$($filter.IcmpType)" -eq 'Any' -and
                (($remote | Sort-Object) -join ',') -eq ((@($want.Remote) | Sort-Object) -join ',')
        }
        if (-not $ok) { "Missing or changed firewall rule: $($want.Name)." }
    }
    Get-NetFirewallProfile -PolicyStore ActiveStore | Where-Object { "$($_.Enabled)" -ne 'True' } | ForEach-Object { "Windows Firewall is off for $($_.Name) networks." }
}

# The names of the rules that "on" switched off are kept in the description of our own rules.
function Get-SwitchedOff {
    @(Get-Ours | ForEach-Object { if ("$($_.Description)".StartsWith($mark)) { $_.Description.Substring($mark.Length).Split(',') } } | Where-Object { $_ } | Sort-Object -Unique)
}

function Restore-Firewall {
    foreach ($name in Get-SwitchedOff) {
        if (-not (Get-NetFirewallRule -Name $name -ErrorAction SilentlyContinue)) {
            throw "The rule $name ($replaced) no longer exists, so it cannot be switched on again. Nothing was removed: this computer stays closed except for port $port. Stop staging and ask for help."
        }
        Enable-NetFirewallRule -Name $name
        if ("$((Get-NetFirewallRule -Name $name).Enabled)" -ne 'True') { throw "The rule $name ($replaced) could not be switched on. Nothing was removed." }
    }
    foreach ($rule in Get-Ours) { Remove-NetFirewallRule -Name (Get-Name $rule) }
}

if ($Action -ne 'check') {
    $me = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
    if (-not $me.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) { throw 'Run this in PowerShell as administrator.' }
}

if ($Action -eq 'off') {
    Restore-Firewall
    'RESTORED: our rules are gone and the earlier rules are as they were.'
    exit 0
}

if (-not $Address) { throw 'Give the Wi-Fi address, for example -Address 192.168.1.51' }
$net = Get-Network $Address

if ($Action -eq 'on') {
    Restore-Firewall
    $toSwitchOff = @(Get-Blockers $net | Where-Object { $_.DisplayName -eq $replaced })
    $other = @(Get-Blockers $net | Where-Object { $_.DisplayName -ne $replaced })
    if ($other.Count) { throw "Another rule also blocks port ${port}: $($other.DisplayName -join ', '). Nothing was changed." }
    $note = $mark + (@($toSwitchOff | ForEach-Object { Get-Name $_ }) -join ',')

    foreach ($rule in Get-Plan $net) {
        $new = @{ Group = $group; DisplayName = "${group}: $($rule.Name)"; Description = $note; Direction = 'Inbound'; Profile = 'Any'; Action = $rule.Action; Protocol = $rule.Protocol; RemoteAddress = $rule.Remote }
        if ($rule.Protocol -in 'TCP', 'UDP') { $new.LocalPort = $rule.Ports }
        New-NetFirewallRule @new | Out-Null
    }

    # Only once Windows itself reports every Block rule as in place.
    $missing = @(Get-RuleProblems $net 'Block')
    if ($missing.Count) { Restore-Firewall; $missing; 'Nothing was opened. The firewall is as it was.'; exit 1 }
    foreach ($rule in $toSwitchOff) { Disable-NetFirewallRule -Name (Get-Name $rule) }
}

$problems = @(Get-RuleProblems $net) + @(Get-Blockers $net | ForEach-Object { "Phones cannot connect: the rule $($_.DisplayName) blocks port $port." })
if ($problems.Count) { $problems; 'NOT READY'; exit 1 }
"READY: only devices on this Wi-Fi can connect, and only to port $port."
exit 0
