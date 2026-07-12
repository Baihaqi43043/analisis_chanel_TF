import csv
import glob
import os
import re

def extract_summary(csv_path):
    summary = {
        "Channel": os.path.basename(csv_path).replace('.csv', ''),
        "Win Rate": "-",
        "Real RR": "-",
        "Profit Factor": "-",
        "EV (R)": "-",
        "Max DD": "-",
        "Status": "-",
        "Total Trades": 0
    }
    
    if not os.path.exists(csv_path):
        return None

    with open(csv_path, 'r', encoding='utf-8') as f:
        lines = f.readlines()
        content = "".join(lines)
        
        # Ekstrak data menggunakan regex dari footer CSV
        def get_val(pattern, text):
            match = re.search(pattern, text)
            return match.group(1).strip() if match else "-"

        total_trades_str = get_val(r"Total Trades:,\s*(\d+)", content)
        summary["Total Trades"] = int(total_trades_str) if total_trades_str.isdigit() else 0
        summary["Win Rate"] = get_val(r"Win Rate:,([\d\.]*%)", content)
        summary["Real RR"] = get_val(r"Average Win RR:,(1:[\d\.]+)", content)
        summary["Profit Factor"] = get_val(r"Profit Factor:,([\d\.]+)", content)
        summary["EV (R)"] = get_val(r"Expected Value \(R\):,([\d\.]+R)", content)
        summary["Max DD"] = get_val(r"Max Drawdown:,\$([\d\.]+)", content)
        
        # Ekstrak Status dari baris Current Balance
        status_match = re.search(r"Current Balance:,\$[\d\.]+, \((.*?)\)", content)
        summary["Status"] = status_match.group(1) if status_match else "-"

    return summary

def main():
    csv_files = glob.glob("*.csv")
    csv_files = [f for f in csv_files if "LEADERBOARD" not in f] # Kecualikan diri sendiri
    
    data_list = []
    for f in csv_files:
        data = extract_summary(f)
        if data and data["Total Trades"] > 0:
            data_list.append(data)
    
    # Sortir berdasarkan EV (R) tertinggi
    data_list.sort(key=lambda x: float(x["EV (R)"].replace('R', '') if 'R' in x["EV (R)"] else 0), reverse=True)

    output_file = "LEADERBOARD.csv"
    header = ["Rank", "Channel", "Win Rate", "Real RR (W:L)", "Profit Factor", "EV (R)", "Max DD ($)", "Status", "Karakteristik"]
    
    with open(output_file, 'w', newline='', encoding='utf-8') as f:
        writer = csv.writer(f)
        writer.writerow(header)
        
        for i, d in enumerate(data_list, 1):
            # Tentukan karakteristik secara otomatis sederhana
            rr_val = float(d["Real RR"].split(':')[-1]) if ':' in d["Real RR"] else 0
            wr_val = float(d["Win Rate"].replace('%', '')) if '%' in d["Win Rate"] else 0
            
            char = ""
            if wr_val > 55: char = "High Win Rate, Low RR"
            elif wr_val < 40 and rr_val > 2: char = "Low WR, High RR"
            elif wr_val >= 40 and rr_val >= 2: char = "Balanced Expert"
            else: char = "Moderate Style"

            medal = " 🏆" if i == 1 else ""
            writer.writerow([
                i, d["Channel"] + medal, d["Win Rate"], d["Real RR"], 
                d["Profit Factor"], d["EV (R)"], d["Max DD"], d["Status"], char
            ])

    print(f"\nLeaderboard berhasil dibuat: {output_file}")
    print("-" * 30)
    for i, d in enumerate(data_list[:3], 1):
        print(f"{i}. {d['Channel']} - EV: {d['EV (R)']}")

if __name__ == "__main__":
    main()
