<aside class="sidebar">
  <a class="brand" href="/nexalife/dashboard.php"><span>N</span>NexaLife</a>
  <nav>
    <a href="/nexalife/dashboard.php">Dashboard</a>
    <a href="/nexalife/modules/expenses.php">Expenses</a>
    <a href="/nexalife/modules/income.php">Income</a>
    <a href="/nexalife/modules/habits.php">Habit Tracker</a>
    <a href="/nexalife/modules/goals.php">Goals</a>
    <a href="/nexalife/modules/diary.php" title="Memoire">📖 Memoire</a>
    <a href="/nexalife/notifications.php">Notifications</a>
  </nav>
</aside>
<main class="main">
  <header class="topbar">
    <span><?= e(date('l, d M Y')) ?></span>
    <div><a href="/nexalife/profile.php"><?= e($_SESSION['user']['full_name'] ?? 'User') ?></a>
      <a href="/nexalife/logout.php">Logout</a></div>
  </header>
  <div class="content">
