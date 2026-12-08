/**
 * @file
 * Interactive charts for the Hostel Owner dashboard.
 */

(function (Drupal, drupalSettings, once) {
  'use strict';

  Drupal.behaviors.hostelDashboardCharts = {
    attach: function (context) {
      if (typeof window.Chart === 'undefined') {
        return;
      }

      const data = drupalSettings.hostelDashboard || {};

      // Expense breakdown by category bar chart.
      once('hostel-expense-chart', '#hostel-expense-chart', context).forEach(function (canvas) {
        const categories = (data.expenseCategories && data.expenseCategories.labels) || [];
        const amounts = (data.expenseCategories && data.expenseCategories.values) || [];

        if (!categories.length) {
          return;
        }

        new window.Chart(canvas.getContext('2d'), {
          type: 'bar',
          data: {
            labels: categories,
            datasets: [{
              label: 'Expenses (₹)',
              data: amounts,
              backgroundColor: [
                '#4f46e5', '#0ea5e9', '#10b981', '#f59e0b',
                '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6'
              ],
              borderRadius: 8,
              maxBarThickness: 42
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              legend: { display: false },
              tooltip: {
                callbacks: {
                  label: function (ctx) {
                    return '₹' + Number(ctx.parsed.y || 0).toLocaleString('en-IN', {
                      minimumFractionDigits: 2,
                      maximumFractionDigits: 2
                    });
                  }
                }
              }
            },
            scales: {
              y: {
                beginAtZero: true,
                grid: { color: '#f1f5f9' },
                ticks: {
                  callback: function (value) {
                    return '₹' + Number(value).toLocaleString('en-IN');
                  }
                }
              },
              x: {
                grid: { display: false }
              }
            }
          }
        });
      });

      // Inventory health doughnut chart.
      once('hostel-inventory-chart', '#hostel-inventory-chart', context).forEach(function (canvas) {
        const health = data.inventoryHealth || { available: 0, lowStock: 0, outOfStock: 0 };
        const total = (health.available || 0) + (health.lowStock || 0) + (health.outOfStock || 0);

        if (total === 0) {
          return;
        }

        new window.Chart(canvas.getContext('2d'), {
          type: 'doughnut',
          data: {
            labels: ['Available', 'Low Stock', 'Out of Stock'],
            datasets: [{
              data: [health.available, health.lowStock, health.outOfStock],
              backgroundColor: ['#10b981', '#f59e0b', '#ef4444'],
              borderWidth: 0,
              hoverOffset: 6
            }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
              legend: {
                position: 'bottom',
                labels: {
                  usePointStyle: true,
                  padding: 16
                }
              }
            }
          }
        });
      });
    }
  };
})(Drupal, drupalSettings, once);
