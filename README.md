# Cloud-Based Smart RO, UV and TDS Monitoring & Prediction Software

A web application that monitors simulated RO + UV water purifiers, estimates filter life with machine learning, flags unusual readings and produces reports. BCA final-year major project. No hardware and no paid services are needed.

**Technology:** HTML5, CSS3, JavaScript, Bootstrap 5, Chart.js, PHP 8, MySQL, Python 3, scikit-learn, pandas, NumPy.

## Run it on XAMPP

1. Put the project folder inside `C:\xampp\htdocs`.
2. Start Apache and MySQL in the XAMPP control panel.
3. Open `http://localhost/Mahi_9/` and choose **Sign in**. On a new computer this opens the setup page, which creates the database and your administrator account. Setup takes up to a minute if you include the demo data.

`php install.php` in a terminal does the same and creates these demo logins:

| Role | Email | Password |
| --- | --- | --- |
| Administrator | admin@aquasense.test | Admin@1234 |
| User | user@aquasense.test | User@1234 |

Change or delete both accounts before putting the project online.

### Python on another computer

`ml/runtime` holds a portable Python for Windows, so nothing has to be installed. Git ignores that folder because it is about 340 MB. If you copy the project without it, install Python 3.12 or newer and run `ml/setup_ml.bat` once. Without Python the site still works, but it uses a simple PHP formula, and the pages say so.

## Demonstration in five minutes

1. On the home page, move the sliders to show how hard water wears filters faster.
2. Sign in as the demo user and press **Start live readings**. Each reading is one simulated hour.
3. Set **Water condition** to *Leaking RO membrane* and let a few readings arrive. Output TDS rises and an alert opens. Press **Run AI analysis** to mark the readings as unusual.
4. Set it back to *Normal*, then use **Skip ahead, 30 days** until a filter is due.
5. On **Filters and AI**, record the replacement and show that the estimate restarts.
6. Open **Reports** and download the CSV.
7. Sign in as the administrator to show users, all purifiers and the activity log.

## How it works

```
Simulator or typed reading -> PHP checks limits -> MySQL -> Python models -> dashboard, alerts, reports
```

| Path | Purpose |
| --- | --- |
| `index.html` | Public home page |
| `index.php` | The application; opens every page in `pages/` |
| `api.php` | JSON for the live dashboard |
| `export.php` | CSV reports |
| `install.php` | First-time setup; refuses to run again |
| `app/simulator.php` | Software sensors and filter wear |
| `app/ai.php` | Sends data to Python and saves the results |
| `app/alerts.php` | Alert rules |
| `database/schema.sql` | Seven tables |
| `ml/generate_dataset.py` | Creates the simulated training data |
| `ml/train_model.py` | Trains and tests both models |
| `ml/predict.py` | Makes predictions when PHP asks |
| `ml/simulation_params.json` | Assumptions shared by PHP and Python |

### The AI models

| Task | Algorithm | Test result on unseen simulated data |
| --- | --- | --- |
| Filter life | Random Forest Regressor | 29 days average error, R² 0.93. Counting down from rated life alone: 146 days average error |
| Unusual readings | Isolation Forest | Found all 87 planted faults; 85% of warnings were correct |

- The simulator gives every filter a hidden quality and a hidden wear value. The model never receives either one. It sees only what a real system could know: days used, litres, input TDS and recent TDS reduction.
- The "likely" range shown for a filter contained the true value 64% of the time in testing, so treat it as a rough guide.
- UV lamp life is counted from hours of use against a 9,000-hour rating. It is not a machine learning result.
- The training data comes from the same rules as the simulator, so these scores say how well the models learned the simulation. They do not show accuracy on a real purifier.

## Put it in the cloud

1. Create a MySQL database with a provider that has a free tier. Check its current limits first.
2. Deploy this folder to a host that builds from a `Dockerfile`. The image includes Python and trains the models.
3. Set these variables on the host:

| Variable | Meaning |
| --- | --- |
| `AQUA_DB_HOST`, `AQUA_DB_PORT` | Database address |
| `AQUA_DB_NAME`, `AQUA_DB_USER`, `AQUA_DB_PASS` | Database name and login |
| `AQUA_DB_SSL_CA` | `/etc/ssl/certs/ca-certificates.crt` if the database requires an encrypted connection |

4. Open `/install.php` on the new site straight away and create your own administrator. Until you do, anyone who finds the address could.

Ordinary PHP hosting also works, but usually without Python, so predictions fall back to the PHP formula.

## Limits

The software does not purify or measure real water. Readings are simulated or typed in, and predictions are estimates. It cannot certify that water is safe to drink.
