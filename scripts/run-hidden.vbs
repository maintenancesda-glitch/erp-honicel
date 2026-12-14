' Menjalankan script tanpa jendela CMD/PowerShell.
' Dipakai oleh Startup shortcut dan Scheduled Task ("Honicel ERP Scheduler",
' "Honicel ERP Watchdog") supaya tidak ada jendela yang muncul-muncul.
'
' Pemakaian:
'   wscript.exe //B //Nologo run-hidden.vbs "D:\path\script.cmd"
'   wscript.exe //B //Nologo run-hidden.vbs "D:\path\script.ps1"

Option Explicit

Dim shell, target

If WScript.Arguments.Count = 0 Then WScript.Quit 1

target = WScript.Arguments(0)
Set shell = CreateObject("WScript.Shell")

If LCase(Right(target, 4)) = ".ps1" Then
    shell.Run "powershell.exe -NoProfile -ExecutionPolicy Bypass -File """ & target & """", 0, False
Else
    shell.Run "cmd /c """ & target & """", 0, False
End If
