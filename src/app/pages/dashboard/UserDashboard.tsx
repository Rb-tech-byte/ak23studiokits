import React, { useState } from 'react';
import { Outlet, useLocation } from 'react-router';
import { Sidebar } from '../../components/dashboard/Sidebar';
import { DashboardHeader } from '../../components/dashboard/DashboardHeader';

export function UserDashboard() {
  const [isSidebarOpen, setIsSidebarOpen] = useState(window.innerWidth >= 1024);
  const location = useLocation();

  // Determine title based on path
  const getTitle = () => {
    const path = location.pathname;
    if (path === '/dashboard') return 'Overview';
    if (path.includes('/library')) return 'Purchased Kits';
    if (path.includes('/orders')) return 'Order History';
    if (path.includes('/settings')) return 'Account Settings';
    if (path.includes('/reviews')) return 'Manage Reviews';
    if (path.includes('/affiliate')) return 'Affiliate Dashboard';
    if (path.includes('/admin/affiliates')) return 'Affiliate Management';
    if (path.includes('/admin/cash-payments')) return 'Cash Payment Requests';
    return 'Dashboard';
  };

  return (
    <div className="flex min-h-screen bg-background">
      <Sidebar isOpen={isSidebarOpen} onClose={() => setIsSidebarOpen(false)} />
      
      <div className="flex-1 flex flex-col min-w-0">
        <DashboardHeader onMenuClick={() => setIsSidebarOpen(!isSidebarOpen)} title={getTitle()} />
        
        <main className="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-10">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
