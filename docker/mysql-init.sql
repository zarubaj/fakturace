-- uživatel aplikace smí zakládat a mazat i testovací DB (fakturace_test_N, fakturace_e2e)
GRANT ALL PRIVILEGES ON `fakturace%`.* TO 'fakturace'@'%';
FLUSH PRIVILEGES;
