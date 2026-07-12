import json
import csv
import os
import glob
from collections import defaultdict

# --- KONFIGURASI PROP FIRM 15K ---
INITIAL_BALANCE = 15000
RISK_AMOUNT = INITIAL_BALANCE * 0.01 
P1_TARGET_PCT = 0.08 
P2_TARGET_PCT = 0.05 
MAX_DD_LIMIT = 1500 

RISK_PIPS_CONFIG = {
    "XAUUSD": 150,      
    "DEFAULT_FOREX": 100 
}

PIP_VALUE_CONFIG = {
    "XAUUSD": 1,      
    "DEFAULT": 10      
}

def analyze_file(input_path):
    # Nama output disesuaikan dengan nama input (.txt -> .csv)
    output_path = input_path.replace('.txt', '.csv')
    
    with open(input_path, 'r') as f:
        try:
            content = f.read().replace('][', ',').replace('] [', ',').replace(']\n[', ',')
            data = json.loads(content)
            if not isinstance(data, list): return # Lewati jika bukan format trade
        except:
            return # Lewati jika file bukan JSON valid

    print(f"Memproses: {os.path.basename(input_path)} -> {os.path.basename(output_path)}")

    header = ['No', 'Tanggal', 'Kapan Aktif', 'Kapan Close', 'Simbol', 'Tipe', 'Entry', 'SL Plan', 'TP Plan', 'Lot', 'RR', 'Harga Close', 'Pips', 'Status', 'PnL ($)', 'Balance ($)', 'Phase Status']

    current_balance = INITIAL_BALANCE
    peak_balance = INITIAL_BALANCE
    current_phase = "Phase 1"
    phase_profit = 0
    max_drawdown = 0
    rows = []

    wins, losses = 0, 0
    win_pnl, loss_pnl = 0, 0
    win_rr_sum = 0
    total_net_pnl = 0 

    # Sortir trade berdasarkan waktu close secara ascending
    data.sort(key=lambda x: x.get('close_time', '0000-00-00'))

    for i, t in enumerate(data, 1):
        symbol = t.get('symbol', 'UNKNOWN')
        op_type = t.get('op', 0)
        entry_price = float(t.get('price', 0))
        actual_pips = t.get('pips', 0) / 10
        tp_target_pips = t.get('tp_pips', 0) / 10
        
        risk_divisor = RISK_PIPS_CONFIG.get(symbol, RISK_PIPS_CONFIG["DEFAULT_FOREX"])
        pip_value = PIP_VALUE_CONFIG.get(symbol, PIP_VALUE_CONFIG["DEFAULT"])
        
        # Penyesuaian Skala Harga (Pips ke Point)
        if symbol == "XAUUSD":
            price_scale = 10 
        elif any(jpy in symbol for jpy in ["JPY", "XAGUSD"]):
            price_scale = 100
        else:
            price_scale = 10000

        if op_type in [0, 4]: # BUY / BUY STOP
            sl_plan = entry_price - (risk_divisor / price_scale)
            tp_plan = entry_price + (tp_target_pips / price_scale) if tp_target_pips > 0 else 0
        else: # SELL / SELL STOP
            sl_plan = entry_price + (risk_divisor / price_scale)
            tp_plan = entry_price - (tp_target_pips / price_scale) if tp_target_pips > 0 else 0

        lot = RISK_AMOUNT / (risk_divisor * pip_value)
        rr_ratio = actual_pips / risk_divisor
        
        close_time = t.get('close_time', '0000-00-00')
        open_time = t.get('open_time', '-')
        tanggal = close_time.split(' ')[0] if close_time else "-"

        pnl = (actual_pips / risk_divisor) * RISK_AMOUNT
        current_balance += pnl
        phase_profit += pnl
        total_net_pnl += pnl
        
        if actual_pips > 0:
            wins += 1; win_pnl += pnl; win_rr_sum += rr_ratio; status = "✅ WIN"
        elif actual_pips < 0:
            losses += 1; loss_pnl += abs(pnl); status = "❌ LOSS"
        else:
            status = "⚪ CANCELLED" if op_type in [4, 5] else "⚪ BREAKEVEN"; pnl = 0

        # Absolute Drawdown: Jarak di bawah modal awal (15,000)
        current_dd = max(0, INITIAL_BALANCE - current_balance)
        if current_dd > max_drawdown: max_drawdown = current_dd

        phase_display = current_phase
        if current_phase == "Phase 1" and phase_profit >= (INITIAL_BALANCE * P1_TARGET_PCT):
            phase_display = "✅ P1 CLEARED (RESET)"
            current_phase = "Phase 2"; current_balance = INITIAL_BALANCE; peak_balance = INITIAL_BALANCE; phase_profit = 0
        elif current_phase == "Phase 2" and phase_profit >= (INITIAL_BALANCE * P2_TARGET_PCT):
            phase_display = "✅ P2 CLEARED (RESET)"
            current_phase = "Funded"; current_balance = INITIAL_BALANCE; peak_balance = INITIAL_BALANCE; phase_profit = 0

        rows.append([
            i, tanggal, open_time, close_time, symbol, {0:"BUY",1:"SELL",2:"BREAKEVEN",4:"BUY STOP",5:"SELL STOP"}.get(op_type, op_type),
            f"{entry_price:.5f}" if price_scale > 100 else f"{entry_price:.2f}", 
            f"{sl_plan:.5f}" if price_scale > 100 else f"{sl_plan:.2f}", 
            f"{tp_plan:.5f}" if tp_plan > 0 and price_scale > 100 else (f"{tp_plan:.2f}" if tp_plan > 0 else "-"),
            f"{lot:.2f}", f"1:{rr_ratio:.1f}" if rr_ratio != 0 else "-",
            f"{float(t.get('close_price', 0)):.5f}" if price_scale > 100 else f"{float(t.get('close_price', 0)):.2f}", 
            f"{actual_pips:+.1f}",
            status, f"{pnl:+.2f}", f"{current_balance:.2f}", phase_display
        ])

    total_trades = wins + losses
    win_rate = (wins / total_trades * 100) if total_trades > 0 else 0
    avg_win_pips = (win_rr_sum * risk_divisor / wins) if wins > 0 else 0
    
    # Menghitung rata-rata pips saat loss
    loss_pips_sum = 0
    for r in rows:
        if r[13] == "❌ LOSS":
            loss_pips_sum += abs(float(r[12]))
    avg_loss_pips = (loss_pips_sum / losses) if losses > 0 else 0
    
    # RR yang sebenarnya (Win vs Loss)
    avg_win_rr = (avg_win_pips / avg_loss_pips) if avg_loss_pips > 0 else 0
    profit_factor = (win_pnl / loss_pnl) if loss_pnl > 0 else 0
    
    # Expected Value (EV)
    expected_value_usd = (total_net_pnl / total_trades) if total_trades > 0 else 0
    expected_value_r = (expected_value_usd / RISK_AMOUNT) if RISK_AMOUNT > 0 else 0

    dd_status = "PASS" if max_drawdown <= (INITIAL_BALANCE * 0.1) else "❌ FAILED"
    
    with open(output_path, 'w', newline='', encoding='utf-8') as f:
        writer = csv.writer(f)
        writer.writerow(header)
        writer.writerows(rows)
        writer.writerow([])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', '--- PERFORMANCE SUMMARY ---', '', ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Total Trades:', total_trades, ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Win Rate:', f"{win_rate:.1f}%", ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Average Win RR:', f"1:{avg_win_rr:.1f}", ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Profit Factor:', f"{profit_factor:.2f}", ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Expected Value ($):', f"${expected_value_usd:.2f}", 'per trade'])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Expected Value (R):', f"{expected_value_r:.2f}R", 'per trade'])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Max Drawdown:', f"${max_drawdown:.2f}", dd_status])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Current Balance:', f"${current_balance:.2f}", f"({current_phase if dd_status == 'PASS' else 'FAILED'})"])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Total Cumulative PnL:', f"${total_net_pnl:+.2f}", ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', '--- RECOMMENDED LOTS (1% RISK) ---', '', ''])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'XAUUSD (Gold):', '1.00 Lot', '(SL 150 pips)'])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Forex JPY Pairs:', '0.15 Lot', '(SL 100 pips)'])
        writer.writerow(['', '', '', '', '', '', '', '', '', '', '', '', '', '', 'Forex Standard:', '0.15 Lot', '(SL 100 pips)'])

def main():
    # Cari semua file .txt di direktori saat ini
    txt_files = glob.glob("*.txt")
    if not txt_files:
        print("Tidak ada file .txt untuk diproses.")
        return

    for file in txt_files:
        analyze_file(file)
    
    print("\nSelesai! Semua file berhasil dianalisa.")

if __name__ == "__main__":
    main()
