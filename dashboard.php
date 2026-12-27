<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
$user = require_login();
$uid = (int) $user['id'];
$month = date('Y-m');

$incomeStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) c FROM income WHERE user_id=? AND DATE_FORMAT(transaction_date,'%Y-%m')=?");
$incomeStmt->execute([$uid, $month]);
$monthlyIncome = (float) $incomeStmt->fetch()['c'];

$expenseStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) c FROM expenses WHERE user_id=? AND DATE_FORMAT(expense_date,'%Y-%m')=?");
$expenseStmt->execute([$uid, $month]);
$monthlyExpenses = (float) $expenseStmt->fetch()['c'];
$remainingBalance = $monthlyIncome - $monthlyExpenses;
$savingsRate = $monthlyIncome > 0 ? ($remainingBalance / $monthlyIncome) * 100 : 0;

$chartLabels = [];
$chartIncome = [];
$chartExpenses = [];
for ($i = 5; $i >= 0; $i--) {
    $date = new DateTime('first day of this month');
    $date->modify("-{$i} months");
    $key = $date->format('Y-m');
    $chartLabels[] = $date->format('M');

    $incomeStmt->execute([$uid, $key]);
    $chartIncome[] = (float) $incomeStmt->fetch()['c'];

    $expenseStmt->execute([$uid, $key]);
    $chartExpenses[] = (float) $expenseStmt->fetch()['c'];
}

$categoryStmt = $pdo->prepare("SELECT category, SUM(amount) total FROM expenses WHERE user_id=? AND DATE_FORMAT(expense_date,'%Y-%m')=? GROUP BY category ORDER BY total DESC");
$categoryStmt->execute([$uid, $month]);
$expenseCategories = $categoryStmt->fetchAll();

$transactionStmt = $pdo->prepare("
    SELECT *
    FROM (
        SELECT transaction_date, amount, source AS label, 'Income' AS transaction_type
        FROM income
        WHERE user_id=?
        UNION ALL
        SELECT expense_date AS transaction_date, amount, category AS label, 'Expense' AS transaction_type
        FROM expenses
        WHERE user_id=?
    ) AS transactions
    ORDER BY transaction_date DESC
    LIMIT 6
");
$transactionStmt->execute([$uid, $uid]);
$recentTransactions = $transactionStmt->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/sidebar.php';
?>
<section class="page-heading">
  <div><h1>Welcome back, <?= e($user['full_name']) ?></h1><p>Here is your financial overview.</p></div>
</section>
<section class="stats stats-four">
  <article><span>Monthly income</span><strong>₹<?= number_format($monthlyIncome, 2) ?></strong></article>
  <article><span>Monthly expenses</span><strong>₹<?= number_format($monthlyExpenses, 2) ?></strong></article>
  <article><span>Remaining balance</span><strong>₹<?= number_format($remainingBalance, 2) ?></strong></article>
  <article><span>Savings rate</span><strong><?= number_format($savingsRate, 1) ?>%</strong></article>
</section>

<section class="dashboard-charts">
  <article class="panel chart-panel">
    <h2>Income trend</h2>
    <canvas id="incomeChart" aria-label="Monthly income chart"></canvas>
  </article>
  <article class="panel chart-panel">
    <h2>Expense trend</h2>
    <canvas id="expenseChart" aria-label="Monthly expenses chart"></canvas>
  </article>
</section>

<section class="dashboard-insights">
  <article class="panel chart-panel category-panel">
    <h2>Expenses by category</h2>
    <?php if ($expenseCategories): ?>
      <canvas id="categoryChart" aria-label="Expenses by category chart"></canvas>
    <?php else: ?>
      <p class="muted empty-chart">No expenses recorded this month.</p>
    <?php endif; ?>
  </article>
  <article class="panel recent-panel">
    <div class="panel-heading-row"><h2>Recent transactions</h2><div class="quick-actions compact">
      <a href="/nexalife/modules/income.php">Add income</a>
      <a href="/nexalife/modules/expenses.php">Add expense</a>
    </div></div>
    <?php if ($recentTransactions): ?>
      <?php foreach ($recentTransactions as $transaction): ?>
        <div class="transaction-row">
          <div><strong><?= e($transaction['label']) ?></strong><small><?= e(date('d M Y', strtotime($transaction['transaction_date']))) ?></small></div>
          <span class="<?= $transaction['transaction_type'] === 'Income' ? 'income-value' : 'expense-value' ?>">
            <?= $transaction['transaction_type'] === 'Income' ? '+' : '-' ?>₹<?= number_format((float) $transaction['amount'], 2) ?>
          </span>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <p class="muted">No transactions yet.</p>
    <?php endif; ?>
  </article>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const chartLabels = <?= json_encode($chartLabels) ?>;
const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  scales: { y: { beginAtZero: true, grid: { color: '#edf1f7' } }, x: { grid: { display: false } } },
  plugins: { legend: { display: false } }
};
new Chart(document.getElementById('incomeChart'), {
  type: 'line',
  data: { labels: chartLabels, datasets: [    { label: 'Income', data: <?= json_encode($chartIncome) ?>, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,.14)', fill: true, tension: .35, pointRadius: 4 }] },
  options: chartOptions
});
new Chart(document.getElementById('expenseChart'), {
  type: 'line',
  data: { labels: chartLabels, datasets: [{ label: 'Expenses', data: <?= json_encode($chartExpenses) ?>, borderColor: '#0891b2', backgroundColor: 'rgba(8,145,178,.14)', fill: true, tension: .35, pointRadius: 4 }] },
  options: chartOptions
});
<?php if ($expenseCategories): ?>
new Chart(document.getElementById('categoryChart'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_column($expenseCategories, 'category')) ?>,
    datasets: [{ data: <?= json_encode(array_map(fn($row) => (float) $row['total'], $expenseCategories)) ?>, backgroundColor: ['#2563eb','#38bdf8','#0891b2','#60a5fa','#1d4ed8','#0e7490','#64748b'] }]
  },
  options: { responsive: true, maintainAspectRatio: false, cutout: '65%', plugins: { legend: { position: 'right' } } }
});
<?php endif; ?>
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
