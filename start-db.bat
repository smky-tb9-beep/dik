@echo off
rem Starts the project-only MariaDB on 127.0.0.1:3307 (data in storage\mysql).
"D:\xampp\mysql\bin\mysqld.exe" --defaults-file="%~dp0storage\mysql\my.ini" --standalone --console
