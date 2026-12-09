import React from "react";
import { Link } from "react-router-dom";

const ServicePill = ({ name, icon, link = "/layanan" }) => {
  return (
    <Link
      to={link}
      className="flex items-center gap-2 bg-white border border-primary px-5 py-2.5 rounded-full hover:bg-primary hover:border-primary group active:scale-[0.98] active:bg-primary shadow-sm hover:shadow-md transition-all duration-200 ease-in-out"
    >
      <span className="material-symbols-outlined text-[18px] text-primary group-hover:text-secondary transition-colors duration-200">
        {icon}
      </span>
      <span className="text-xs md:text-sm font-semibold tracking-wide text-primary group-hover:text-white transition-colors duration-200">
        {name}
      </span>
    </Link>
  );
};

export default ServicePill;
